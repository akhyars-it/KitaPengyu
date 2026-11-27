<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\SplitMethod;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Creates this month's copy of each recurring bill, and from the 26th
 * (Asia/Kuala_Lumpur) also next month's, so housemates can see and settle
 * upcoming bills early. Generation is silent: it writes an audit entry but
 * sends no notifications.
 *
 * A series is a root bill (recurring_source_id null) plus every bill
 * generated from it (recurring_source_id = root id). The latest bill before
 * the current month is the template: editing or switching off recurrence on
 * the latest bill changes or stops the series.
 */
class RecurringExpenseGenerator
{
    public const TIMEZONE = 'Asia/Kuala_Lumpur';

    /**
     * From this day of the month, next month's bills are generated too.
     */
    public const NEXT_MONTH_LEAD_DAY = 26;

    public function __construct(
        private SplitCalculator $splits,
        private AuditLogger $audit,
    ) {}

    public function generate(?CarbonInterface $asOf = null): int
    {
        $asOf = ($asOf ?? now(self::TIMEZONE))->copy()->timezone(self::TIMEZONE)->startOfDay();

        // Current month: unchanged catch-up, due once the recurrence day arrives.
        $created = $this->generateMonth($asOf->format('Y-m'), $asOf, $asOf);

        if ($asOf->day >= self::NEXT_MONTH_LEAD_DAY) {
            $nextMonthStart = $asOf->copy()->startOfMonth()->addMonth();

            // Next month, early: every active series, whatever its day.
            $created += $this->generateMonth($nextMonthStart->format('Y-m'), $nextMonthStart, null);
        }

        return $created;
    }

    /**
     * Generate one month's bills for every series.
     *
     * @param  CarbonInterface  $monthAnchor  Any date in the target month; sets the clamped due date.
     * @param  CarbonInterface|null  $dueBy  Only generate series whose day has arrived by this date; null generates every series.
     */
    private function generateMonth(string $targetMonth, CarbonInterface $monthAnchor, ?CarbonInterface $dueBy): int
    {
        $created = 0;

        foreach ($this->templates($targetMonth) as $template) {
            if (! $template->is_recurring || $template->recurrence_day_of_month === null) {
                continue;
            }

            if ($dueBy !== null && ! $this->isDue($template, $dueBy)) {
                continue;
            }

            try {
                if ($this->generateFor($template, $targetMonth, $monthAnchor)) {
                    $created++;
                }
            } catch (Throwable $exception) {
                // One bad series must not stop every other house's bills.
                Log::error('Recurring expense generation failed', [
                    'expense_id' => $template->id,
                    'target_month' => $targetMonth,
                    'exception' => $exception->getMessage(),
                ]);
            }
        }

        return $created;
    }

    /**
     * The latest bill of every series dated before the target month, in
     * houses that are not archived.
     *
     * @return Collection<int, Expense>
     */
    private function templates(string $targetMonth): Collection
    {
        return Expense::query()
            ->where(fn ($query) => $query->where('is_recurring', true)->orWhereNotNull('recurring_source_id'))
            ->where('year_month', '<', $targetMonth)
            ->whereHas('house', fn ($query) => $query->whereNull('archived_at'))
            ->with(['participants', 'house'])
            ->orderByDesc('year_month')
            ->orderByDesc('id')
            ->get()
            ->unique(fn (Expense $expense) => $this->seriesId($expense))
            ->values();
    }

    /**
     * Due once the (month-end clamped) recurrence day has arrived this month,
     * so a missed scheduler run is caught up on the next run in the month.
     */
    private function isDue(Expense $template, CarbonInterface $asOf): bool
    {
        return $asOf->day >= $this->dueDay((int) $template->recurrence_day_of_month, $asOf);
    }

    private function dueDay(int $recurrenceDay, CarbonInterface $asOf): int
    {
        return min($recurrenceDay, $asOf->daysInMonth);
    }

    private function generateFor(Expense $template, string $targetMonth, CarbonInterface $monthAnchor): bool
    {
        $seriesId = $this->seriesId($template);

        if ($this->alreadyGenerated($seriesId, $targetMonth)) {
            return false;
        }

        $house = $template->house;
        $adminId = $house->activeAdmin()?->user_id;

        if ($adminId === null) {
            return false;
        }

        $activeIds = $house->activeMembers()->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        [$shares, $percentages, $responsible, $reassignedSen] = $this->rebuildSplit($template, $activeIds, $adminId);
        $departed = $template->participants
            ->reject(fn (ExpenseParticipant $row) => $row->remainder_only || in_array($row->user_id, $activeIds, true))
            ->count();

        try {
            DB::transaction(function () use ($template, $targetMonth, $monthAnchor, $seriesId, $shares, $percentages, $responsible, $reassignedSen, $departed): void {
                $clone = $template->replicate(['receipt_path', 'year_month', 'due_date', 'recurring_source_id']);
                $clone->year_month = $targetMonth;
                $clone->receipt_path = null;
                $clone->due_date = $template->due_date === null
                    ? null
                    : Carbon::instance($monthAnchor->copy()->day($this->dueDay((int) $template->recurrence_day_of_month, $monthAnchor)));
                $clone->recurring_source_id = $seriesId;
                $clone->save();

                foreach ($shares as $userId => $amountSen) {
                    ExpenseParticipant::query()->create([
                        'expense_id' => $clone->id,
                        'user_id' => $userId,
                        'amount_sen' => $amountSen,
                        'percentage' => $percentages[$userId] ?? null,
                        'remainder_only' => ! in_array($userId, $responsible, true),
                        'payment_status' => PaymentStatus::Unpaid,
                    ]);
                }

                $this->audit->recurringExpenseGenerated($clone, $template, $departed, $reassignedSen);
            });
        } catch (UniqueConstraintViolationException) {
            return false; // Another run created this month first.
        }

        return true;
    }

    private function alreadyGenerated(int $seriesId, string $targetMonth): bool
    {
        return Expense::withTrashed()
            ->where('year_month', $targetMonth)
            ->where(fn ($query) => $query->where('recurring_source_id', $seriesId)->orWhere('id', $seriesId))
            ->exists();
    }

    private function seriesId(Expense $expense): int
    {
        return $expense->recurring_source_id ?? $expense->id;
    }

    /**
     * Rebuild the split for this month from members who are still active.
     * Anything that belonged to a housemate who has left goes to the current
     * admin, and the audit log says so, so the total never changes silently.
     *
     * @param  list<int>  $activeIds
     * @return array{0: array<int, int>, 1: array<int, string>, 2: list<int>, 3: int}
     */
    private function rebuildSplit(Expense $template, array $activeIds, int $adminId): array
    {
        $total = $template->amount_sen;
        $responsibleRows = $template->participants->reject(fn (ExpenseParticipant $row) => $row->remainder_only);
        $activeRows = $responsibleRows->filter(fn (ExpenseParticipant $row) => in_array($row->user_id, $activeIds, true));

        if ($template->split_method === SplitMethod::Custom) {
            $amounts = $activeRows->mapWithKeys(fn ($row) => [$row->user_id => $row->amount_sen])->all();
            $reassigned = $total - array_sum($amounts);

            if ($reassigned > 0) {
                $amounts[$adminId] = ($amounts[$adminId] ?? 0) + $reassigned;
            }

            return [$this->splits->custom($total, $amounts), [], array_keys($amounts), $reassigned];
        }

        if ($template->split_method === SplitMethod::Percentage) {
            $basisPoints = $activeRows
                ->mapWithKeys(fn ($row) => [$row->user_id => $this->splits->percentagesToBasisPoints([(string) $row->percentage])[0] ?? 0])
                ->filter()
                ->all();
            $reassignedPoints = 10000 - array_sum($basisPoints);

            if ($reassignedPoints > 0) {
                $basisPoints[$adminId] = ($basisPoints[$adminId] ?? 0) + $reassignedPoints;
            }

            $percentages = array_map(fn (int $points) => $this->basisPointsToPercentage($points), $basisPoints);
            $shares = $this->splits->percentage($total, $percentages, $adminId);
            $reassignedSen = $reassignedPoints > 0 ? $this->splits->floorShare($reassignedPoints, $total) : 0;

            return [$shares, $percentages, array_keys($basisPoints), $reassignedSen];
        }

        $responsible = $activeRows->pluck('user_id')->map(fn ($id) => (int) $id)->values()->all();
        $reassigned = 0;

        if ($responsible === []) {
            $responsible = [$adminId];
            $reassigned = $responsibleRows->isEmpty() ? 0 : $total;
        }

        return [$this->splits->equal($total, $responsible, $adminId), [], $responsible, $reassigned];
    }

    private function basisPointsToPercentage(int $points): string
    {
        return intdiv($points, 100).'.'.str_pad((string) ($points % 100), 2, '0', STR_PAD_LEFT);
    }
}

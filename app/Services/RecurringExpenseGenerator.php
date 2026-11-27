<?php

namespace App\Services;

use App\Enums\RecurringSeriesStatus;
use App\Models\RecurringSeries;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Creates this month's copy of each active recurring series, and from the 26th
 * (Asia/Kuala_Lumpur) also next month's, so housemates can see and settle
 * upcoming bills early. Generation is silent: it writes an audit entry but
 * sends no notifications.
 */
class RecurringExpenseGenerator
{
    public const TIMEZONE = 'Asia/Kuala_Lumpur';

    /**
     * From this day of the month, next month's bills are generated too.
     */
    public const NEXT_MONTH_LEAD_DAY = 26;

    public function __construct(
        private RecurringSeriesService $series,
    ) {}

    public function generate(?CarbonInterface $asOf = null): int
    {
        $asOf = ($asOf ?? now(self::TIMEZONE))->copy()->timezone(self::TIMEZONE)->startOfDay();

        $created = $this->generateMonth($asOf->format('Y-m'), $asOf, $asOf);

        if ($asOf->day >= self::NEXT_MONTH_LEAD_DAY) {
            $nextMonthStart = $asOf->copy()->startOfMonth()->addMonth();
            $created += $this->generateMonth($nextMonthStart->format('Y-m'), $nextMonthStart, null);
        }

        return $created;
    }

    /**
     * @param  CarbonInterface  $monthAnchor  Any date in the target month; sets the clamped due date.
     * @param  CarbonInterface|null  $dueBy  Only generate series whose day has arrived; null generates every series.
     */
    private function generateMonth(string $targetMonth, CarbonInterface $monthAnchor, ?CarbonInterface $dueBy): int
    {
        $created = 0;

        foreach ($this->activeSeries() as $series) {
            if ($dueBy !== null && ! $this->isDue($series, $dueBy)) {
                continue;
            }

            try {
                $expense = $this->series->generateBill(
                    $series,
                    $targetMonth,
                    Carbon::instance($monthAnchor->copy()->startOfMonth()),
                );

                if ($expense !== null) {
                    $created++;
                }
            } catch (Throwable $exception) {
                Log::error('Recurring expense generation failed', [
                    'recurring_series_id' => $series->id,
                    'target_month' => $targetMonth,
                    'exception' => $exception->getMessage(),
                ]);
            }
        }

        return $created;
    }

    /**
     * @return Collection<int, RecurringSeries>
     */
    private function activeSeries(): Collection
    {
        return RecurringSeries::query()
            ->where('status', RecurringSeriesStatus::Active)
            ->whereHas('house', fn ($query) => $query->whereNull('archived_at'))
            ->with(['members', 'house'])
            ->orderBy('id')
            ->get();
    }

    private function isDue(RecurringSeries $series, CarbonInterface $asOf): bool
    {
        return $asOf->day >= min($series->recurrence_day_of_month, $asOf->daysInMonth);
    }
}

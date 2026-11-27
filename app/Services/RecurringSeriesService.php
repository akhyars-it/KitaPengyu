<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\RecurringSeriesStatus;
use App\Enums\SplitMethod;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use App\Models\House;
use App\Models\RecurringSeries;
use App\Models\RecurringSeriesMember;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class RecurringSeriesService
{
    public function __construct(
        private SplitCalculator $splits,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $responsibleUserIds
     * @param  array<int|string, string|null>  $customAmounts
     * @param  array<int|string, string|null>  $percentages
     */
    public function create(
        House $house,
        User $admin,
        array $attributes,
        array $responsibleUserIds,
        array $customAmounts = [],
        array $percentages = [],
        bool $generateCurrentMonth = false,
    ): RecurringSeries {
        $this->assertActiveMembers($house, $responsibleUserIds);

        return DB::transaction(function () use ($house, $admin, $attributes, $responsibleUserIds, $customAmounts, $percentages, $generateCurrentMonth) {
            $series = RecurringSeries::query()->create([
                ...$attributes,
                'house_id' => $house->id,
                'status' => RecurringSeriesStatus::Active,
                'stopped_at' => null,
                'created_by' => $admin->id,
            ]);

            $this->syncMembers(
                $series,
                SplitMethod::from($attributes['split_method']),
                $responsibleUserIds,
                $customAmounts,
                $percentages,
            );

            $this->audit->recurringSeriesCreated($series->fresh(['members']), $admin);

            if ($generateCurrentMonth) {
                $month = Carbon::now(RecurringExpenseGenerator::TIMEZONE);
                $this->generateBill($series->fresh(['members', 'house']), $month->format('Y-m'), $month);
            }

            return $series->fresh(['members']);
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $responsibleUserIds
     * @param  array<int|string, string|null>  $customAmounts
     * @param  array<int|string, string|null>  $percentages
     */
    public function update(
        RecurringSeries $series,
        House $house,
        User $admin,
        array $attributes,
        array $responsibleUserIds,
        array $customAmounts = [],
        array $percentages = [],
    ): RecurringSeries {
        $this->assertActiveMembers($house, $responsibleUserIds);

        return DB::transaction(function () use ($series, $admin, $attributes, $responsibleUserIds, $customAmounts, $percentages) {
            $locked = RecurringSeries::query()->whereKey($series->id)->lockForUpdate()->firstOrFail();

            if (! $locked->canBeEdited()) {
                throw ValidationException::withMessages([
                    'series' => 'Stopped recurring bills cannot be edited.',
                ]);
            }

            $before = $this->snapshot($locked);

            $locked->update($attributes);
            $locked->members()->delete();
            $this->syncMembers(
                $locked,
                SplitMethod::from($attributes['split_method']),
                $responsibleUserIds,
                $customAmounts,
                $percentages,
            );

            $fresh = $locked->fresh(['members']);
            $this->audit->recurringSeriesUpdated($fresh, $admin, $before, $this->snapshot($fresh));

            return $fresh;
        });
    }

    public function pause(RecurringSeries $series, User $admin): RecurringSeries
    {
        return DB::transaction(function () use ($series, $admin) {
            $locked = RecurringSeries::query()->whereKey($series->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isActive()) {
                throw ValidationException::withMessages([
                    'series' => 'Only active recurring bills can be paused.',
                ]);
            }

            $locked->update(['status' => RecurringSeriesStatus::Paused]);
            $this->audit->recurringSeriesPaused($locked->fresh(), $admin);

            return $locked->fresh();
        });
    }

    public function resume(RecurringSeries $series, User $admin): RecurringSeries
    {
        return DB::transaction(function () use ($series, $admin) {
            $locked = RecurringSeries::query()->whereKey($series->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isPaused()) {
                throw ValidationException::withMessages([
                    'series' => 'Only paused recurring bills can be resumed.',
                ]);
            }

            $locked->update([
                'status' => RecurringSeriesStatus::Active,
                'stopped_at' => null,
            ]);
            $this->audit->recurringSeriesResumed($locked->fresh(), $admin);

            return $locked->fresh();
        });
    }

    public function stop(RecurringSeries $series, User $admin): RecurringSeries
    {
        return DB::transaction(function () use ($series, $admin) {
            $locked = RecurringSeries::query()->whereKey($series->id)->lockForUpdate()->firstOrFail();

            if ($locked->isStopped()) {
                throw ValidationException::withMessages([
                    'series' => 'This recurring bill is already stopped.',
                ]);
            }

            $locked->update([
                'status' => RecurringSeriesStatus::Stopped,
                'stopped_at' => now(),
            ]);
            $this->audit->recurringSeriesStopped($locked->fresh(), $admin);

            return $locked->fresh();
        });
    }

    /**
     * Create the monthly expense for a series when none exists yet (including soft-deleted).
     */
    public function generateBill(RecurringSeries $series, string $targetMonth, Carbon $monthAnchor): ?Expense
    {
        if ($this->alreadyGenerated($series->id, $targetMonth)) {
            return null;
        }

        $house = $series->house;
        $adminId = $house->activeAdmin()?->user_id;

        if ($adminId === null) {
            return null;
        }

        $activeIds = $house->activeMembers()->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        [$shares, $percentages, $responsible, $reassignedSen] = $this->rebuildSplit($series, $activeIds, $adminId);
        $departed = $series->members
            ->reject(fn (RecurringSeriesMember $row) => in_array($row->user_id, $activeIds, true))
            ->count();

        try {
            return DB::transaction(function () use ($series, $targetMonth, $monthAnchor, $shares, $percentages, $responsible, $reassignedSen, $departed, $adminId) {
                $dueDay = min($series->recurrence_day_of_month, $monthAnchor->daysInMonth);

                $expense = Expense::query()->create([
                    'house_id' => $series->house_id,
                    'name' => $series->name,
                    'description' => $series->description,
                    'notes' => $series->notes,
                    'category' => $series->category,
                    'amount_sen' => $series->amount_sen,
                    'year_month' => $targetMonth,
                    'due_date' => $monthAnchor->copy()->day($dueDay)->toDateString(),
                    'split_method' => $series->split_method->value,
                    'created_by' => $series->created_by ?? $adminId,
                    'is_recurring' => $series->isActive(),
                    'recurrence_day_of_month' => $series->recurrence_day_of_month,
                    'recurring_series_id' => $series->id,
                ]);

                foreach ($shares as $userId => $amountSen) {
                    ExpenseParticipant::query()->create([
                        'expense_id' => $expense->id,
                        'user_id' => $userId,
                        'amount_sen' => $amountSen,
                        'percentage' => $percentages[$userId] ?? null,
                        'remainder_only' => ! in_array($userId, $responsible, true),
                        'payment_status' => PaymentStatus::Unpaid,
                    ]);
                }

                $this->audit->recurringExpenseGenerated($expense, $series, $departed, $reassignedSen);

                return $expense;
            });
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    /**
     * Attach a freshly created one-off expense to a new active series (create-expense shortcut).
     *
     * @param  list<int>  $responsibleUserIds
     * @param  array<int|string, string|null>  $customAmounts
     * @param  array<int|string, string|null>  $percentages
     */
    public function createFromExpense(
        Expense $expense,
        array $responsibleUserIds,
        array $customAmounts = [],
        array $percentages = [],
    ): RecurringSeries {
        $series = RecurringSeries::query()->create([
            'house_id' => $expense->house_id,
            'name' => $expense->name,
            'description' => $expense->description,
            'notes' => $expense->notes,
            'category' => $expense->category,
            'amount_sen' => $expense->amount_sen,
            'split_method' => $expense->split_method->value,
            'recurrence_day_of_month' => (int) $expense->recurrence_day_of_month,
            'status' => RecurringSeriesStatus::Active,
            'stopped_at' => null,
            'created_by' => $expense->created_by,
        ]);

        $this->syncMembers(
            $series,
            $expense->split_method,
            $responsibleUserIds,
            $customAmounts,
            $percentages,
        );

        $expense->forceFill(['recurring_series_id' => $series->id])->save();

        return $series->fresh(['members']);
    }

    public function alreadyGenerated(int $seriesId, string $targetMonth): bool
    {
        return Expense::withTrashed()
            ->where('recurring_series_id', $seriesId)
            ->where('year_month', $targetMonth)
            ->exists();
    }

    /**
     * @param  list<int>  $activeIds
     * @return array{0: array<int, int>, 1: array<int, string>, 2: list<int>, 3: int}
     */
    public function rebuildSplit(RecurringSeries $series, array $activeIds, int $adminId): array
    {
        $total = $series->amount_sen;
        $members = $series->members;
        $activeMembers = $members->filter(fn (RecurringSeriesMember $row) => in_array($row->user_id, $activeIds, true));

        if ($series->split_method === SplitMethod::Custom) {
            $amounts = $activeMembers
                ->mapWithKeys(fn (RecurringSeriesMember $row) => [$row->user_id => (int) $row->amount_sen])
                ->all();
            $reassigned = $total - array_sum($amounts);

            if ($reassigned > 0) {
                $amounts[$adminId] = ($amounts[$adminId] ?? 0) + $reassigned;
            }

            if ($amounts === []) {
                $amounts = [$adminId => $total];
                $reassigned = $total;
            }

            return [$this->splits->custom($total, $amounts), [], array_keys($amounts), max(0, $reassigned)];
        }

        if ($series->split_method === SplitMethod::Percentage) {
            $basisPoints = $activeMembers
                ->mapWithKeys(fn (RecurringSeriesMember $row) => [
                    $row->user_id => $this->splits->percentagesToBasisPoints([(string) $row->percentage])[0] ?? 0,
                ])
                ->filter()
                ->all();
            $reassignedPoints = 10000 - array_sum($basisPoints);

            if ($reassignedPoints > 0) {
                $basisPoints[$adminId] = ($basisPoints[$adminId] ?? 0) + $reassignedPoints;
            }

            if ($basisPoints === []) {
                $basisPoints = [$adminId => 10000];
                $reassignedPoints = 10000;
            }

            $percentages = array_map(fn (int $points) => $this->basisPointsToPercentage($points), $basisPoints);
            $shares = $this->splits->percentage($total, $percentages, $adminId);
            $reassignedSen = $reassignedPoints > 0 ? $this->splits->floorShare($reassignedPoints, $total) : 0;

            return [$shares, $percentages, array_keys($basisPoints), $reassignedSen];
        }

        $responsible = $activeMembers->pluck('user_id')->map(fn ($id) => (int) $id)->values()->all();
        $reassigned = 0;

        if ($responsible === []) {
            // Equal series with no stored members (legacy backfill) → all active housemates.
            $responsible = $activeIds !== [] ? $activeIds : [$adminId];
            $reassigned = $members->isNotEmpty() ? $total : 0;
        }

        return [$this->splits->equal($total, $responsible, $adminId), [], $responsible, $reassigned];
    }

    /**
     * @param  list<int>  $responsibleUserIds
     * @param  array<int|string, string|null>  $customAmounts
     * @param  array<int|string, string|null>  $percentages
     */
    private function syncMembers(
        RecurringSeries $series,
        SplitMethod $method,
        array $responsibleUserIds,
        array $customAmounts,
        array $percentages,
    ): void {
        foreach ($responsibleUserIds as $userId) {
            $payload = [
                'recurring_series_id' => $series->id,
                'user_id' => (int) $userId,
                'amount_sen' => null,
                'percentage' => null,
            ];

            if ($method === SplitMethod::Custom) {
                $amount = $customAmounts[$userId] ?? $customAmounts[(string) $userId] ?? null;

                if ($amount === null || $amount === '') {
                    throw ValidationException::withMessages([
                        'custom_amounts' => 'Enter an amount for each selected housemate.',
                    ]);
                }

                $payload['amount_sen'] = Money::toSen((string) $amount);
            }

            if ($method === SplitMethod::Percentage) {
                $percentage = $percentages[$userId] ?? $percentages[(string) $userId] ?? null;

                if ($percentage === null || $percentage === '') {
                    throw ValidationException::withMessages([
                        'percentages' => 'Enter a percentage for each responsible housemate.',
                    ]);
                }

                $payload['percentage'] = (string) $percentage;
            }

            RecurringSeriesMember::query()->create($payload);
        }

        if ($method === SplitMethod::Custom) {
            $sum = (int) $series->members()->sum('amount_sen');

            if ($sum !== $series->amount_sen) {
                // Members were just inserted; re-read from memory via calculator instead.
                try {
                    $amounts = [];

                    foreach ($responsibleUserIds as $userId) {
                        $amount = $customAmounts[$userId] ?? $customAmounts[(string) $userId] ?? null;
                        $amounts[(int) $userId] = Money::toSen((string) $amount);
                    }

                    $this->splits->custom($series->amount_sen, $amounts);
                } catch (InvalidArgumentException $exception) {
                    throw ValidationException::withMessages([
                        'custom_amounts' => $exception->getMessage(),
                    ]);
                }
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(RecurringSeries $series): array
    {
        $series->loadMissing('members');

        return [
            'name' => $series->name,
            'description' => $series->description,
            'notes' => $series->notes,
            'category' => $series->category,
            'amount_sen' => $series->amount_sen,
            'split_method' => $series->split_method->value,
            'recurrence_day_of_month' => $series->recurrence_day_of_month,
            'status' => $series->status->value,
            'members' => $series->members->map(fn (RecurringSeriesMember $member) => [
                'user_id' => $member->user_id,
                'amount_sen' => $member->amount_sen,
                'percentage' => $member->percentage !== null ? (string) $member->percentage : null,
            ])->values()->all(),
        ];
    }

    private function basisPointsToPercentage(int $points): string
    {
        return intdiv($points, 100).'.'.str_pad((string) ($points % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * @param  list<int>  $userIds
     */
    private function assertActiveMembers(House $house, array $userIds): void
    {
        $activeIds = $house->activeMembers()->pluck('user_id')->all();

        foreach ($userIds as $userId) {
            if (! in_array($userId, $activeIds, true)) {
                throw ValidationException::withMessages([
                    'responsible_user_ids' => 'You can only assign active housemates to a recurring bill.',
                ]);
            }
        }
    }
}

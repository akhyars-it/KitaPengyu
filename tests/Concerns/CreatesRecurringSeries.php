<?php

namespace Tests\Concerns;

use App\Enums\RecurringSeriesStatus;
use App\Enums\SplitMethod;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use App\Models\House;
use App\Models\RecurringSeries;
use App\Models\RecurringSeriesMember;
use App\Models\User;
use App\Services\SplitCalculator;

trait CreatesRecurringSeries
{
    /**
     * Seed a legacy-style monthly bill linked to an active RecurringSeries.
     *
     * @param  list<User>  $members
     */
    protected function recurringBill(
        House $house,
        User $admin,
        int $day,
        array $members,
        string $month = '2026-09',
        int $amountSen = 10000,
        ?string $dueDate = null,
        string $name = 'WiFi',
        string $category = 'WiFi / Internet',
        SplitMethod $splitMethod = SplitMethod::Equal,
        RecurringSeriesStatus $status = RecurringSeriesStatus::Active,
    ): Expense {
        $series = RecurringSeries::factory()->create([
            'house_id' => $house->id,
            'created_by' => $admin->id,
            'name' => $name,
            'category' => $category,
            'amount_sen' => $amountSen,
            'split_method' => $splitMethod,
            'recurrence_day_of_month' => $day,
            'status' => $status,
            'stopped_at' => $status === RecurringSeriesStatus::Stopped ? now() : null,
        ]);

        foreach ($members as $member) {
            RecurringSeriesMember::factory()->create([
                'recurring_series_id' => $series->id,
                'user_id' => $member->id,
            ]);
        }

        $expense = Expense::factory()->create([
            'house_id' => $house->id,
            'created_by' => $admin->id,
            'name' => $name,
            'category' => $category,
            'amount_sen' => $amountSen,
            'year_month' => $month,
            'split_method' => $splitMethod,
            'due_date' => $dueDate,
            'is_recurring' => $status === RecurringSeriesStatus::Active,
            'recurrence_day_of_month' => $day,
            'recurring_series_id' => $series->id,
        ]);

        $shares = app(SplitCalculator::class)->equal(
            $amountSen,
            array_map(fn (User $user) => $user->id, $members),
            $admin->id,
        );

        foreach ($shares as $userId => $amount) {
            ExpenseParticipant::factory()->create([
                'expense_id' => $expense->id,
                'user_id' => $userId,
                'amount_sen' => $amount,
            ]);
        }

        return $expense;
    }
}

<?php

namespace Database\Factories;

use App\Enums\RecurringSeriesStatus;
use App\Enums\SplitMethod;
use App\Models\House;
use App\Models\RecurringSeries;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RecurringSeries>
 */
class RecurringSeriesFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'house_id' => House::factory(),
            'name' => 'House Rent',
            'description' => null,
            'notes' => null,
            'category' => 'House Rent',
            'amount_sen' => 150000,
            'split_method' => SplitMethod::Equal,
            'recurrence_day_of_month' => 1,
            'status' => RecurringSeriesStatus::Active,
            'stopped_at' => null,
            'created_by' => User::factory(),
        ];
    }

    public function paused(): static
    {
        return $this->state(fn () => [
            'status' => RecurringSeriesStatus::Paused,
            'stopped_at' => null,
        ]);
    }

    public function stopped(): static
    {
        return $this->state(fn () => [
            'status' => RecurringSeriesStatus::Stopped,
            'stopped_at' => now(),
        ]);
    }
}

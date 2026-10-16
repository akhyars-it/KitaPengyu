<?php

namespace Database\Factories;

use App\Enums\SplitMethod;
use App\Models\Expense;
use App\Models\House;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'house_id' => House::factory(),
            'name' => 'Electricity',
            'category' => 'Electricity',
            'amount_sen' => 43882,
            'year_month' => now('Asia/Kuala_Lumpur')->format('Y-m'),
            'split_method' => SplitMethod::Equal,
            'created_by' => User::factory(),
            'is_recurring' => false,
            'recurrence_day_of_month' => null,
        ];
    }
}

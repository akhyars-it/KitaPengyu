<?php

namespace Database\Factories;

use App\Models\RecurringSeries;
use App\Models\RecurringSeriesMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RecurringSeriesMember>
 */
class RecurringSeriesMemberFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'recurring_series_id' => RecurringSeries::factory(),
            'user_id' => User::factory(),
            'amount_sen' => null,
            'percentage' => null,
        ];
    }
}

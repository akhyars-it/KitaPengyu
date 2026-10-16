<?php

namespace Database\Factories;

use App\Enums\DepositStatus;
use App\Models\Deposit;
use App\Models\House;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Deposit>
 */
class DepositFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'house_id' => House::factory(),
            'user_id' => User::factory(),
            'name' => 'Security deposit',
            'amount_sen' => 100000,
            'status' => DepositStatus::Held,
        ];
    }

    public function refunded(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => DepositStatus::Refunded,
        ]);
    }

    public function forfeited(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => DepositStatus::Forfeited,
        ]);
    }
}

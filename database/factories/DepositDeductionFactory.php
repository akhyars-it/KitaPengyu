<?php

namespace Database\Factories;

use App\Models\Deposit;
use App\Models\DepositDeduction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DepositDeduction>
 */
class DepositDeductionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'deposit_id' => Deposit::factory(),
            'amount_sen' => 10000,
            'description' => 'Unpaid utility bill',
        ];
    }
}

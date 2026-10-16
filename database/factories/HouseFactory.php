<?php

namespace Database\Factories;

use App\Models\House;
use App\Models\User;
use App\Services\HouseCodeGenerator;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<House>
 */
class HouseFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true).' House',
            'address' => fake()->city(),
            'description' => fake()->optional()->sentence(),
            'rental_due_date' => '1st of every month',
            'number_of_rooms' => fake()->numberBetween(2, 6),
            'house_code' => fn () => app(HouseCodeGenerator::class)->unique(),
            'house_code_enabled' => true,
            'payment_instructions' => 'DuitNow to 012-3456789 (Iqbal)',
            'created_by' => User::factory(),
        ];
    }
}

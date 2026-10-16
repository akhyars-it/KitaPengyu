<?php

namespace Database\Factories;

use App\Enums\MemberRole;
use App\Enums\MemberStatus;
use App\Models\House;
use App\Models\HouseMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HouseMember>
 */
class HouseMemberFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'house_id' => House::factory(),
            'user_id' => User::factory(),
            'role' => MemberRole::Housemate,
            'status' => MemberStatus::Active,
            'joined_at' => now(),
            'room_type' => null,
            'residence_start_date' => null,
            'contract_end_date' => null,
            'parking_lot_number' => null,
        ];
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => MemberRole::Admin,
        ]);
    }

    public function left(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => MemberStatus::Left,
            'left_at' => now(),
        ]);
    }
}

<?php

namespace Tests\Concerns;

use App\Models\House;
use App\Models\HouseMember;
use App\Models\User;

trait CreatesHouses
{
    /**
     * @return array{0: User, 1: House}
     */
    protected function createHouseWithAdmin(?User $admin = null): array
    {
        $admin ??= User::factory()->create();

        $house = House::factory()->create([
            'created_by' => $admin->id,
        ]);

        HouseMember::factory()->admin()->create([
            'house_id' => $house->id,
            'user_id' => $admin->id,
        ]);

        return [$admin, $house];
    }

    protected function addHousemate(House $house, ?User $user = null): User
    {
        $user ??= User::factory()->create();

        HouseMember::factory()->create([
            'house_id' => $house->id,
            'user_id' => $user->id,
        ]);

        return $user;
    }
}

<?php

namespace App\Policies;

use App\Models\House;
use App\Models\HouseMember;
use App\Models\User;

class HousePolicy
{
    public function view(User $user, House $house): bool
    {
        return $this->activeMembership($user, $house) !== null;
    }

    public function update(User $user, House $house): bool
    {
        return $this->activeMembership($user, $house)?->isAdmin() ?? false;
    }

    public function manageMembers(User $user, House $house): bool
    {
        return $this->update($user, $house);
    }

    private function activeMembership(User $user, House $house): ?HouseMember
    {
        $membership = $user->activeMembership;

        if ($membership === null || $membership->house_id !== $house->id) {
            return null;
        }

        return $membership;
    }
}

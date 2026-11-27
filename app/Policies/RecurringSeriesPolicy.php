<?php

namespace App\Policies;

use App\Models\RecurringSeries;
use App\Models\User;

class RecurringSeriesPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->activeMembership !== null;
    }

    public function view(User $user, RecurringSeries $recurringSeries): bool
    {
        $membership = $user->activeMembership;

        return $membership !== null && $membership->house_id === $recurringSeries->house_id;
    }

    public function create(User $user): bool
    {
        return $user->activeMembership?->isAdmin() ?? false;
    }

    public function update(User $user, RecurringSeries $recurringSeries): bool
    {
        return $this->view($user, $recurringSeries)
            && $user->activeMembership->isAdmin()
            && $recurringSeries->canBeEdited();
    }

    public function pause(User $user, RecurringSeries $recurringSeries): bool
    {
        return $this->view($user, $recurringSeries)
            && $user->activeMembership->isAdmin()
            && $recurringSeries->isActive();
    }

    public function resume(User $user, RecurringSeries $recurringSeries): bool
    {
        return $this->view($user, $recurringSeries)
            && $user->activeMembership->isAdmin()
            && $recurringSeries->isPaused();
    }

    public function stop(User $user, RecurringSeries $recurringSeries): bool
    {
        return $this->view($user, $recurringSeries)
            && $user->activeMembership->isAdmin()
            && ! $recurringSeries->isStopped();
    }
}

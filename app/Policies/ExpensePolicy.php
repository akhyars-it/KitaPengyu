<?php

namespace App\Policies;

use App\Models\Expense;
use App\Models\User;

class ExpensePolicy
{
    public function view(User $user, Expense $expense): bool
    {
        $membership = $user->activeMembership;

        return $membership !== null && $membership->house_id === $expense->house_id;
    }

    public function create(User $user): bool
    {
        return $user->activeMembership?->isAdmin() ?? false;
    }

    public function update(User $user, Expense $expense): bool
    {
        return $this->view($user, $expense)
            && $user->activeMembership->isAdmin()
            && ! $expense->isLocked();
    }

    public function delete(User $user, Expense $expense): bool
    {
        return $this->update($user, $expense);
    }
}

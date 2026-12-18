<?php

namespace App\Policies;

use App\Models\User;

/** History: Admins can read it; nobody can change it. */
class StockMovementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() && $user->isApproved();
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(): bool
    {
        return false;
    }

    public function delete(): bool
    {
        return false;
    }
}

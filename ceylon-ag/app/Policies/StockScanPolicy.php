<?php

namespace App\Policies;

use App\Models\User;

/** Admins scan and read the history; nobody can change it. */
class StockScanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() && $user->isApproved();
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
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

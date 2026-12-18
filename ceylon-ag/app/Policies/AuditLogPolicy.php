<?php

namespace App\Policies;

use App\Models\User;

/** Admins can read the audit trail. Nobody can change it. */
class AuditLogPolicy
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

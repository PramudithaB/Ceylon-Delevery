<?php

namespace App\Policies\Concerns;

use App\Models\User;

trait AdminHasFullAccess
{
    /**
     * Inactive accounts can do nothing; active Admins can do everything.
     * Returning null hands the decision to the policy method (Delivery Men).
     */
    public function before(User $user, string $ability): ?bool
    {
        if (! $user->isApproved()) {
            return false;
        }

        return $user->isAdmin() ? true : null;
    }
}

<?php

namespace App\Policies\Concerns;

use App\Models\User;

/**
 * For records only Admins manage. Laravel only calls before() when the policy defines
 * the ability's method, so each standard ability is declared here and denied; before()
 * then grants them to active Admins.
 */
trait AdminOnlyPolicy
{
    use AdminHasFullAccess;

    public function viewAny(User $user): bool
    {
        return false;
    }

    public function view(User $user, mixed $model = null): bool
    {
        return false;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, mixed $model = null): bool
    {
        return false;
    }

    public function delete(User $user, mixed $model = null): bool
    {
        return false;
    }

    /** Bulk delete of several records at once. */
    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, mixed $model = null): bool
    {
        return false;
    }

    public function forceDelete(User $user, mixed $model = null): bool
    {
        return false;
    }
}

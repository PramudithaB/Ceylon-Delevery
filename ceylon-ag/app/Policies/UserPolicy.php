<?php

namespace App\Policies;

use App\Models\User;

/**
 * Managing accounts. Only active Admins, and an Admin can never deactivate, reject or change
 * the role of their own account (so the system can't lose its last Admin by accident).
 */
class UserPolicy
{
    private function activeAdmin(User $user): bool
    {
        return $user->isAdmin() && $user->isApproved();
    }

    public function viewAny(User $user): bool
    {
        return $this->activeAdmin($user);
    }

    public function view(User $user, User $target): bool
    {
        return $user->id === $target->id || $this->activeAdmin($user);
    }

    public function create(User $user): bool
    {
        return $this->activeAdmin($user);
    }

    public function update(User $user, User $target): bool
    {
        return $this->activeAdmin($user);
    }

    public function approve(User $user, User $target): bool
    {
        return $this->activeAdmin($user) && $target->isDeliveryMan() && $target->id !== $user->id;
    }

    public function deactivate(User $user, User $target): bool
    {
        return $this->activeAdmin($user) && $target->id !== $user->id;
    }

    /** A registration: a Delivery Man, or an account that has no role yet. */
    public function reject(User $user, User $target): bool
    {
        return $this->activeAdmin($user) && ($target->isDeliveryMan() || $target->needsRole()) && $target->id !== $user->id;
    }

    /** Give a new registration its first role. */
    public function assignRole(User $user, User $target): bool
    {
        return $this->activeAdmin($user) && $target->id !== $user->id;
    }

    /** Any account except your own; UserRoleService checks the rest (approval, last Admin, open work). */
    public function changeRole(User $user, User $target): bool
    {
        return $this->activeAdmin($user) && $target->id !== $user->id;
    }

    /** Never your own; any account with history, and the last active Admin, is also refused later. */
    public function delete(User $user, User $target): bool
    {
        return $this->activeAdmin($user) && $target->id !== $user->id;
    }
}

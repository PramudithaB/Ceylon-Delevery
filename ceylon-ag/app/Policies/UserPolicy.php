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
        return $this->activeAdmin($user) && $target->isDeliveryMan();
    }

    public function approve(User $user, User $target): bool
    {
        return $this->activeAdmin($user) && $target->isDeliveryMan() && $target->id !== $user->id;
    }

    public function deactivate(User $user, User $target): bool
    {
        return $this->activeAdmin($user) && $target->isDeliveryMan() && $target->id !== $user->id;
    }

    /** Any account except your own; UserRoleService checks the rest (approval, last Admin, open work). */
    public function changeRole(User $user, User $target): bool
    {
        return $this->activeAdmin($user) && $target->id !== $user->id;
    }

    /** Only Delivery Man accounts, never your own; the controller also refuses any account with history. */
    public function delete(User $user, User $target): bool
    {
        return $this->activeAdmin($user) && $target->isDeliveryMan() && $target->id !== $user->id;
    }
}

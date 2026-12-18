<?php

namespace App\Policies;

use App\Enums\SettlementStatus;
use App\Models\DeliveryManSettlement;
use App\Models\User;
use App\Policies\Concerns\AdminHasFullAccess;

class DeliveryManSettlementPolicy
{
    use AdminHasFullAccess {
        before as adminBefore;
    }

    public function before(User $user, string $ability): ?bool
    {
        // A Delivery Man submits their own cash; an Admin never submits for them.
        if ($ability === 'create') {
            return $user->isApproved() && $user->isDeliveryMan();
        }

        return $this->adminBefore($user, $ability);
    }

    public function viewAny(User $user): bool
    {
        return $user->isDeliveryMan();
    }

    public function view(User $user, DeliveryManSettlement $settlement): bool
    {
        return $settlement->delivery_man_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->isDeliveryMan();
    }

    /** Verifying and settling are Admin-only (granted in before()). */
    public function verify(User $user, DeliveryManSettlement $settlement): bool
    {
        return false;
    }

    public function settle(User $user, DeliveryManSettlement $settlement): bool
    {
        return false;
    }

    /** A Delivery Man may withdraw a submission the Admin hasn't touched yet. */
    public function cancel(User $user, DeliveryManSettlement $settlement): bool
    {
        return $settlement->delivery_man_id === $user->id
            && $settlement->status === SettlementStatus::Submitted;
    }
}

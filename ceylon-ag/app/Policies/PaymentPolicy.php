<?php

namespace App\Policies;

use App\Enums\ParcelStatus;
use App\Models\Parcel;
use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if (! $user->isApproved()) {
            return false;
        }

        // Admins decide update/delete in the methods below, so settled money stays locked.
        if ($user->isAdmin() && ! in_array($ability, ['update', 'delete'], true)) {
            return true;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->isDeliveryMan();
    }

    public function view(User $user, Payment $payment): bool
    {
        return $payment->collected_by === $user->id;
    }

    /** A Delivery Man records a collection only for a parcel they are delivering right now. */
    public function create(User $user, ?Parcel $parcel = null): bool
    {
        return $user->isDeliveryMan()
            && $parcel !== null
            && $parcel->assigned_to === $user->id
            && $parcel->status === ParcelStatus::OutForDelivery;
    }

    /** Only an Admin may correct a payment, and never once it is part of a settlement. */
    public function update(User $user, Payment $payment): bool
    {
        return $user->isAdmin() && $payment->settlement_id === null;
    }

    public function delete(User $user, Payment $payment): bool
    {
        return $user->isAdmin() && $payment->settlement_id === null;
    }
}

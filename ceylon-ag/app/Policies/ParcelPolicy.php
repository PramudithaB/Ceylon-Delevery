<?php

namespace App\Policies;

use App\Enums\ParcelStatus;
use App\Models\Parcel;
use App\Models\User;
use App\Policies\Concerns\AdminHasFullAccess;

/**
 * Admin: everything. Delivery Man: only parcels assigned to them now, or that they
 * attempted before (their own delivery history). Everything else is Admin-only.
 */
class ParcelPolicy
{
    use AdminHasFullAccess;

    /** Delivery Men get a list, but the query must be scoped with Parcel::assignedTo(). */
    public function viewAny(User $user): bool
    {
        return $user->isDeliveryMan();
    }

    public function view(User $user, Parcel $parcel): bool
    {
        if (! $user->isDeliveryMan()) {
            return false;
        }

        return $parcel->assigned_to === $user->id
            || $parcel->attempts()->where('delivery_man_id', $user->id)->exists();
    }

    /** Scan out, record delivery outcome or collect payment: only while the parcel is with them. */
    public function deliver(User $user, Parcel $parcel): bool
    {
        return $user->isDeliveryMan()
            && $parcel->assigned_to === $user->id
            && in_array($parcel->status, ParcelStatus::withDeliveryMan(), true);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Parcel $parcel): bool
    {
        return false;
    }

    public function delete(User $user, Parcel $parcel): bool
    {
        return false;
    }

    public function assign(User $user, Parcel $parcel): bool
    {
        return false;
    }

    public function receive(User $user, Parcel $parcel): bool
    {
        return false;
    }

    public function printLabel(User $user, Parcel $parcel): bool
    {
        return false;
    }

    public function export(User $user): bool
    {
        return false;
    }
}

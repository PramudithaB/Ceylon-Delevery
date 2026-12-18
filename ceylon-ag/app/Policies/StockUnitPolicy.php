<?php

namespace App\Policies;

use App\Models\StockUnit;
use App\Models\User;
use App\Policies\Concerns\AdminOnlyPolicy;

/** Admin-only (stock module), except that a rider can see and update the parcels assigned to them. */
class StockUnitPolicy
{
    use AdminOnlyPolicy;

    /** The logged-in rider is the one this parcel is assigned to now. */
    public function handleAsRider(User $user, StockUnit $unit): bool
    {
        return $user->isDeliveryMan() && $user->isApproved() && $user->is_active
            && $unit->rider_id !== null && (int) $unit->rider_id === $user->id && $unit->isOrder();
    }
}

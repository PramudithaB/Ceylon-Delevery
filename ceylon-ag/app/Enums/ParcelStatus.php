<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ParcelStatus: string
{
    use HasOptions;

    case Created = 'created';
    case LabelPrinted = 'label_printed';
    case AtWarehouse = 'at_warehouse';
    case Assigned = 'assigned';
    case OutForDelivery = 'out_for_delivery';
    case Delivered = 'delivered';
    case ReturnPending = 'return_pending';
    case ReturnedToWarehouse = 'returned_to_warehouse';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'New',
            self::LabelPrinted => 'Label Printed',
            self::AtWarehouse => 'At Warehouse',
            self::Assigned => 'Assigned',
            self::OutForDelivery => 'Out for Delivery',
            self::Delivered => 'Delivered',
            self::ReturnPending => 'Return Pending',
            self::ReturnedToWarehouse => 'Returned to Warehouse',
            self::Cancelled => 'Cancelled',
        };
    }

    /** Bootstrap contextual colour for status badges. */
    public function color(): string
    {
        return match ($this) {
            self::Created, self::LabelPrinted => 'secondary',
            self::AtWarehouse => 'info',
            self::Assigned => 'primary',
            self::OutForDelivery => 'warning',
            self::Delivered => 'success',
            self::ReturnPending => 'danger',
            self::ReturnedToWarehouse => 'dark',
            self::Cancelled => 'light',
        };
    }

    /**
     * The statuses a parcel may move to from this one.
     *
     * A failed delivery attempt moves the parcel to ReturnPending: the parcel is still
     * with the Delivery Man. Only a warehouse return scan moves it to ReturnedToWarehouse.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Created => [self::LabelPrinted, self::AtWarehouse, self::Cancelled],
            self::LabelPrinted => [self::AtWarehouse, self::Cancelled],
            self::AtWarehouse => [self::Assigned, self::Cancelled],
            self::Assigned => [self::OutForDelivery, self::AtWarehouse, self::Assigned],
            self::OutForDelivery => [self::Delivered, self::ReturnPending],
            self::ReturnPending => [self::OutForDelivery, self::ReturnedToWarehouse],
            self::ReturnedToWarehouse => [self::Assigned, self::Cancelled],
            self::Delivered, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    public function isFinal(): bool
    {
        return $this->allowedTransitions() === [];
    }

    /** Parcels physically in a warehouse and free to hand to a Delivery Man. */
    public function isAssignable(): bool
    {
        return in_array($this, [self::AtWarehouse, self::ReturnedToWarehouse], true);
    }

    /** Parcels currently held by a Delivery Man. */
    public static function withDeliveryMan(): array
    {
        return [self::Assigned, self::OutForDelivery, self::ReturnPending];
    }
}

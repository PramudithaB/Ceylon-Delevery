<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ScanType: string
{
    use HasOptions;

    case WarehouseReceive = 'warehouse_receive';
    case Assign = 'assign';
    case OutForDelivery = 'out_for_delivery';
    case DeliveryConfirm = 'delivery_confirm';
    case ReturnReceive = 'return_receive';
    case Lookup = 'lookup';

    public function label(): string
    {
        return match ($this) {
            self::WarehouseReceive => 'Received at Warehouse',
            self::Assign => 'Assigned to Delivery Man',
            self::OutForDelivery => 'Out for Delivery',
            self::DeliveryConfirm => 'Delivery Scan',
            self::ReturnReceive => 'Returned to Warehouse',
            self::Lookup => 'Lookup',
        };
    }
}

<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Life of one registered item. Units are created at SavedPendingPrint: the earlier
 * DRAFT and VALIDATED steps belong to the import rows (ImportRowStatus), before units exist.
 */
enum StockUnitStatus: string
{
    use HasOptions;

    case SavedPendingPrint = 'saved_pending_print';
    case Printing = 'printing';
    case PrintFailed = 'print_failed';
    case PrintedConfirmed = 'printed_confirmed';
    case InWarehouse = 'in_warehouse';
    case Shipping = 'shipping';
    case Returned = 'returned';
    case Rescheduled = 'rescheduled';
    case Delivered = 'delivered';
    case Allocated = 'allocated';
    case Dispatched = 'dispatched';
    case ReturnedToWarehouse = 'returned_to_warehouse';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::SavedPendingPrint => 'Pending Print',
            self::Printing => 'Printing',
            self::PrintFailed => 'Print Failed',
            self::PrintedConfirmed => 'Printed',
            self::InWarehouse => 'In Warehouse',
            self::Shipping => 'Shipping',
            self::Returned => 'Returned',
            self::Rescheduled => 'Rescheduled',
            self::Delivered => 'Delivered',
            self::Allocated => 'Allocated',
            self::Dispatched => 'Dispatched',
            self::ReturnedToWarehouse => 'Returned to Warehouse',
            self::Cancelled => 'Cancelled',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::SavedPendingPrint => 'secondary',
            self::Printing => 'info',
            self::PrintFailed => 'danger',
            self::PrintedConfirmed => 'primary',
            self::InWarehouse => 'success',
            self::Shipping => 'primary',
            self::Returned => 'danger',
            self::Rescheduled => 'warning',
            self::Delivered => 'success',
            self::Allocated => 'warning',
            self::Dispatched => 'dark',
            self::ReturnedToWarehouse => 'info',
            self::Cancelled => 'light',
        };
    }

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::SavedPendingPrint => [self::Printing, self::Cancelled],
            // A cancelled print goes back to pending; a failed one is recorded as such.
            self::Printing => [self::PrintedConfirmed, self::PrintFailed, self::SavedPendingPrint],
            self::PrintFailed => [self::Printing, self::Cancelled],
            self::PrintedConfirmed => [self::InWarehouse, self::Cancelled],
            // Scanning a label on the In Warehouse page moves it to Shipping. There is no way back.
            self::InWarehouse => [self::Allocated, self::Shipping],
            // The delivery outcome. Each is final here: nothing moves out of them.
            self::Shipping => [self::Returned, self::Rescheduled, self::Delivered],
            self::Rescheduled => [self::Shipping, self::Returned],
            self::Returned, self::Delivered => [],
            self::Allocated => [self::Dispatched, self::InWarehouse],
            self::Dispatched => [self::ReturnedToWarehouse],
            self::ReturnedToWarehouse => [self::Allocated],
            self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    /** Statuses that may move to $to: used to update many units in one query. */
    public static function allowedSourcesFor(self $to): array
    {
        return array_values(array_filter(self::cases(), fn (self $s) => $s->canTransitionTo($to)));
    }

    /**
     * Shown on the In Warehouse page and in the API. Units whose labels have not been
     * confirmed as printed are never in this list.
     *
     * @return list<self>
     */
    public static function warehouseVisible(): array
    {
        return [self::InWarehouse, self::Allocated, self::ReturnedToWarehouse];
    }

    /**
     * Every status after a confirmed label print: what the API may show.
     *
     * @return list<self>
     */
    public static function labelConfirmed(): array
    {
        return [...self::warehouseVisible(), self::Shipping, self::Returned, self::Rescheduled, self::Delivered];
    }

    /** Free to be scanned into a parcel. */
    public static function available(): array
    {
        return [self::InWarehouse, self::ReturnedToWarehouse];
    }

    public function isWarehouseVisible(): bool
    {
        return in_array($this, self::warehouseVisible(), true);
    }

    /** Labels exist only once confirmed; these are the statuses before that. */
    public function isUnprinted(): bool
    {
        return in_array($this, [self::SavedPendingPrint, self::Printing, self::PrintFailed], true);
    }
}

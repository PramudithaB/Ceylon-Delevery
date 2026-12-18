<?php

namespace App\Services\Orders;

use App\Enums\StockScanResult;
use App\Enums\StockScanType;
use App\Enums\StockUnitStatus;
use App\Exceptions\InvalidStockTransition;
use App\Models\StockScan;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Riders\RiderAssignmentService;
use App\Services\Stock\StockCodeGenerator;
use App\Services\Stock\StockLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Parcel moves after printing, all through StockLedger (status history in stock_movements):
 *
 *   scan on In Warehouse            IN_WAREHOUSE → SHIPPING, assigned to the chosen rider
 *   scan on Shipping, Returned mode SHIPPING → RETURNED
 *   scan on Shipping, Rescheduled   SHIPPING → RESCHEDULED
 *   select and confirm on Shipping  SHIPPING → DELIVERED   (markDelivered)
 *   scan on Rescheduled, To Shipping RESCHEDULED → SHIPPING
 *   scan on Rescheduled, Return      RESCHEDULED → RETURNED
 *
 * A scan finds the parcel by barcode, Item ID, Waybill ID or order number and locks its row,
 * so the same label scanned twice moves it once: the second scan is reported as a duplicate.
 * Nothing is created or deleted; Item ID, Waybill ID and barcode stay. Every scan is logged
 * in stock_scans, refused ones included.
 */
class ShippingService
{
    /** Scan moves "from>to": scan type, columns stamped with the time and the Admin, verb, history note. */
    private const MOVES = [
        'in_warehouse>shipping' => [StockScanType::Ship, 'shipped_at', 'shipped_by', 'moved to Shipping', 'Scanned on In Warehouse: moved to Shipping'],
        'shipping>returned' => [StockScanType::Return, 'returned_at', 'returned_by', 'marked Returned', 'Scanned on Shipping (Returned mode)'],
        'shipping>rescheduled' => [StockScanType::Reschedule, 'rescheduled_at', 'rescheduled_by', 'marked Rescheduled', 'Scanned on Shipping (Rescheduled mode)'],
        'rescheduled>shipping' => [StockScanType::Ship, 'shipped_at', 'shipped_by', 'moved back to Shipping', 'Scanned on Rescheduled (To Shipping mode)'],
        'rescheduled>returned' => [StockScanType::Return, 'returned_at', 'returned_by', 'marked Returned', 'Scanned on Rescheduled (Return mode)'],
    ];

    /** The page a scan comes from when none is given. */
    private const DEFAULT_FROM = ['shipping' => 'in_warehouse', 'returned' => 'shipping', 'rescheduled' => 'shipping'];

    public function __construct(
        private readonly StockLedger $ledger,
        private readonly AuditLogger $audit,
        private readonly RiderAssignmentService $assignments,
    ) {}

    /**
     * Warehouse scan: IN_WAREHOUSE → SHIPPING, and the parcel is assigned to $rider.
     *
     * @return array{result: StockScanResult, message: string, unit: ?StockUnit}
     */
    public function ship(string $rawCode, User $by, ?User $rider = null): array
    {
        return $this->scan($rawCode, StockUnitStatus::Shipping, $by, rider: $rider);
    }

    /**
     * @param  StockUnitStatus  $to  Shipping, Returned or Rescheduled
     * @param  StockUnitStatus|null  $from  the only status accepted (the page scanned on); default by $to
     * @return array{result: StockScanResult, message: string, unit: ?StockUnit}
     */
    public function scan(string $rawCode, StockUnitStatus $to, User $by, ?StockUnitStatus $from = null, ?User $rider = null): array
    {
        $from ??= StockUnitStatus::tryFrom(self::DEFAULT_FROM[$to->value] ?? '');
        [$type, $atColumn, $byColumn, $verb, $note] = self::MOVES[$from?->value.'>'.$to->value]
            ?? throw new InvalidArgumentException("{$from?->value} → {$to->value} is not a scan move.");
        $code = mb_substr(strtoupper(trim($rawCode)), 0, 64);

        // The Warehouse scan gives the parcel to a rider: no rider, no move.
        $assigns = $from === StockUnitStatus::InWarehouse;
        if ($assigns) {
            // Only an active, approved Delivery Man; an Admin (or anyone else) is refused.
            $rider = RiderAssignmentService::resolveRider($rider?->id);
        }

        return DB::transaction(function () use ($code, $to, $by, $from, $type, $atColumn, $byColumn, $verb, $note, $assigns, $rider) {
            $found = $code === '' ? null : StockUnit::findByCode($code, withDeleted: true);
            $unit = $found ? StockUnit::withTrashed()->whereKey($found->id)->lockForUpdate()->first() : null;
            $statusAtScan = $unit?->status;

            [$result, $message] = match (true) {
                $unit === null => [StockScanResult::NotFound, $this->notFound($code)],
                $unit->trashed() => [StockScanResult::InvalidStatus, "{$unit->unit_code} was deleted on {$unit->deleted_at->local()->format('d M Y, H:i')}. It can't be scanned."],
                $unit->status === $to => [StockScanResult::Duplicate, "{$unit->unit_code} is already ".($to === StockUnitStatus::Shipping ? 'in Shipping' : $to->label())
                    .($to === StockUnitStatus::Shipping && $unit->rider ? " with {$unit->rider->name}" : '')
                    ." (scanned {$unit->{$atColumn}?->local()->format('d M Y, H:i')}). Nothing changed."],
                $unit->status->isUnprinted() || $unit->status === StockUnitStatus::PrintedConfirmed => [StockScanResult::NotPrinted, "{$unit->unit_code} is {$unit->status->label()}: its label printing is not confirmed, so it is not In Warehouse yet."],
                $unit->status !== $from => [StockScanResult::InvalidStatus, "{$unit->unit_code} is {$unit->status->label()}. Only {$from->label()} parcels can be {$verb}."],
                default => $this->move($unit, $to, $by, $atColumn, $byColumn, $verb, $note, $assigns ? $rider : $this->reshipRider($unit, $from, $to)),
            };

            StockScan::create([
                'stock_unit_id' => $unit?->id,
                'scanned_code' => $code === '' ? '(empty)' : $code,
                'user_id' => $by->id,
                'scan_type' => $type,
                'result' => $result,
                'status_at_scan' => $statusAtScan?->value,
                'notes' => mb_substr($message, 0, 255),
                'scanned_at' => now(),
            ]);

            return ['result' => $result, 'message' => $message, 'unit' => $unit?->refresh()];
        });
    }

    /**
     * Mark the selected Shipping parcels as Delivered. All or nothing: if any of them is no
     * longer in Shipping (returned, rescheduled, already delivered, deleted), none change.
     *
     * @param  list<int>  $ids
     * @return int parcels marked Delivered
     *
     * @throws ValidationException
     */
    public function markDelivered(array $ids, User $by): int
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            throw ValidationException::withMessages(['units' => 'Select at least one parcel.']);
        }

        return DB::transaction(function () use ($ids, $by) {
            $notOrders = StockUnit::whereIn('id', $ids)->whereNull('order_number')->pluck('unit_code');
            if ($notOrders->isNotEmpty()) {
                throw ValidationException::withMessages(['units' => 'Not a delivery parcel: '.$notOrders->implode(', ').'.']);
            }

            try {
                $count = $this->ledger->transition($ids, StockUnitStatus::Delivered, $by, [
                    'notes' => 'Delivery confirmed on Shipping',
                    'set' => ['delivered_at' => now(), 'delivered_by' => $by->id],
                ]);
            } catch (InvalidStockTransition $e) {
                throw ValidationException::withMessages(['units' => 'Nothing was marked Delivered. These parcels are no longer in Shipping: '
                    .implode(', ', $e->units).'. Refresh the page and select again.']);
            }

            $this->audit->log('delivery.confirmed', null, new: [
                'parcels' => $count,
                'item_ids' => StockUnit::whereIn('id', $ids)->orderBy('id')->pluck('unit_code')->all(),
            ], user: $by);

            return $count;
        });
    }

    /**
     * A Rescheduled parcel going out again starts a new assignment to its rider, dated now, so
     * it belongs to the day it goes out (the previous assignment stays in its history). If that
     * rider can no longer take parcels, it keeps its old assignment; reassign it on Assign Parcels.
     */
    private function reshipRider(StockUnit $unit, ?StockUnitStatus $from, StockUnitStatus $to): ?User
    {
        if ($from !== StockUnitStatus::Rescheduled || $to !== StockUnitStatus::Shipping || ! $unit->rider_id) {
            return null;
        }
        $rider = User::find($unit->rider_id);

        return RiderAssignmentService::isAssignable($rider) ? $rider : null;
    }

    private function move(StockUnit $unit, StockUnitStatus $to, User $by, string $atColumn, string $byColumn, string $verb, string $note, ?User $rider = null): array
    {
        if ($rider) {
            $this->assignments->assign($unit, $rider, $by, $unit->status === StockUnitStatus::Rescheduled ? 'reship' : 'warehouse_scan');
            $note .= " · assigned to {$rider->name}";
        }

        $this->ledger->transition([$unit->id], $to, $by, [
            'source' => 'scan', 'notes' => $note,
            'set' => [$atColumn => now(), $byColumn => $by->id],
        ]);

        $reship = $rider && $unit->status === StockUnitStatus::Rescheduled;

        return [StockScanResult::Ok, "{$unit->unit_code} {$verb}".($rider ? ($reship ? ", out again with {$rider->name}" : " and assigned to {$rider->name}") : '').'.'];
    }

    private function notFound(string $code): string
    {
        if ($code === '') {
            return 'Nothing was scanned.';
        }

        if (StockCodeGenerator::looksLikeBarcode($code) && ! StockCodeGenerator::isValidBarcode($code)) {
            return "{$code} didn't scan correctly (its check digit doesn't match). Scan it again.";
        }

        return "No record has the barcode or ID {$code}.";
    }
}

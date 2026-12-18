<?php

namespace App\Services\Orders;

use App\Enums\StockUnitStatus;
use App\Models\CodCollection;
use App\Models\RiderAssignment;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Finance\FinanceService;
use App\Services\Stock\StockPrintService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin delete of order records. Always a soft delete, never a permanent one.
 *
 * The status stays as it was, Item ID, Waybill ID, barcode, rider assignments and status
 * history stay, and the record leaves every list. The order number is released (kept in
 * deleted_order_number) so the order can be entered again. Who deleted it, when and why
 * is stored and audit-logged.
 *
 * A Delivered parcel can be deleted with a reason: its COD collection is cancelled first
 * (kept, marked voided, any shortfall charge reversed), so Actual Income and the rider's
 * balance are recalculated from the remaining records. Handovers the rider already made are
 * never touched. A parcel a rider has handled needs a reason, and its open assignment is
 * closed as "deleted".
 */
class ItemDeleter
{
    /** Records that can be deleted. */
    public const DELETABLE = [
        StockUnitStatus::SavedPendingPrint, StockUnitStatus::PrintFailed, // Bulk Order Entry, not printed
        StockUnitStatus::InWarehouse, StockUnitStatus::Shipping,
        StockUnitStatus::Returned, StockUnitStatus::Rescheduled, StockUnitStatus::Delivered,
    ];

    private const BEFORE_PRINT = [StockUnitStatus::SavedPendingPrint, StockUnitStatus::PrintFailed];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly StockPrintService $printing,
        private readonly FinanceService $finance,
    ) {}

    public function delete(StockUnit $unit, User $by, ?string $reason = null): void
    {
        $this->deleteMany([$unit->id], $by, $reason);
    }

    /**
     * Delete several records at once: all of them, or none if any one cannot be deleted.
     *
     * @param  array<int, int>  $ids
     * @return int how many were deleted
     */
    public function deleteMany(array $ids, User $by, ?string $reason = null): int
    {
        $reason = trim((string) $reason) ?: null;
        $ids = array_values(array_unique(array_map('intval', $ids)));

        return DB::transaction(function () use ($ids, $by, $reason) {
            $units = StockUnit::whereKey($ids)->orderBy('id')->lockForUpdate()->get();

            if ($units->count() !== count($ids)) {
                throw ValidationException::withMessages(['unit' => count($ids) === 1
                    ? 'That record was already deleted.'
                    : ($ids ? (count($ids) - $units->count()).' of the selected records were already deleted. Nothing was deleted; reload and try again.' : 'Select at least one record.')]);
            }

            $collections = CodCollection::whereIn('stock_unit_id', $ids)->whereNotNull('active_key')->get()->keyBy('stock_unit_id');
            $assigned = RiderAssignment::whereIn('stock_unit_id', $ids)->distinct()->pluck('stock_unit_id')->all();
            $problems = [];
            foreach ($units as $u) {
                if (! in_array($u->status, self::DELETABLE, true)) {
                    $problems[] = "{$u->unit_code} is {$u->status->label()} and cannot be deleted.";
                } elseif ($collections->has($u->id) && $u->status !== StockUnitStatus::Delivered) {
                    $problems[] = "{$u->unit_code} has a COD collection recorded. Void the collection on Finance first.";
                } elseif (! $reason && ($u->status === StockUnitStatus::Delivered || $u->rider_id || in_array($u->id, $assigned, true))) {
                    $problems[] = "{$u->unit_code} ".($u->status === StockUnitStatus::Delivered ? 'is Delivered' : 'has rider history').'. Give a reason for deleting it.';
                }
            }
            if ($problems) {
                throw ValidationException::withMessages(['unit' => (count($ids) > 1 ? 'Nothing was deleted. ' : '').implode(' ', array_slice($problems, 0, 5)).(count($problems) > 5 ? ' (+'.(count($problems) - 5).' more)' : '')]);
            }

            foreach ($units as $u) {
                $snapshot = $u->only(['unit_code', 'waybill_code', 'barcode', 'order_number', 'customer_name', 'city', 'cod_amount', 'rider_id']);

                // A delivered parcel's COD collection is cancelled first, so income and balances follow.
                if ($c = $collections->get($u->id)) {
                    $this->finance->void($c, $by, "Parcel {$u->unit_code} deleted: {$reason}");
                }

                // Close the parcel's current assignment; the assignment itself is kept.
                RiderAssignment::where('stock_unit_id', $u->id)->whereNull('ended_at')
                    ->update(['ended_at' => now(), 'ended_by' => $by->id, 'end_reason' => 'deleted', 'updated_at' => now()]);

                $u->forceFill([
                    'deleted_by' => $by->id,
                    'deleted_order_number' => $u->order_number,
                    'order_number' => null, // frees the number for re-entry; the original stays above
                ])->save();
                $u->delete();

                $this->audit->log('item.deleted', $u, old: [...$snapshot, 'status' => $u->status->value], new: ['reason' => $reason, 'bulk' => count($ids) > 1], user: $by);
            }

            // A batch whose unprinted items were deleted may now have nothing left to print.
            $units->filter(fn ($u) => in_array($u->status, self::BEFORE_PRINT, true))->pluck('batch')->filter()->unique('id')
                ->each(fn ($batch) => $this->printing->refreshBatch($batch, $by));

            return $units->count();
        });
    }
}

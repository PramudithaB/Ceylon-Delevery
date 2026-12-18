<?php

namespace App\Services\Riders;

use App\Enums\CollectionMethod;
use App\Enums\StockScanResult;
use App\Enums\StockUnitStatus;
use App\Models\CodCollection;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\Finance\FinanceService;
use App\Services\Orders\ShippingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * End-of-day check of one rider's parcels: scan back the ones not delivered (Returned or
 * Rescheduled), then confirm the rest as Delivered with their cash COD. Every change goes
 * through the existing status ledger and finance records; nothing is deleted.
 */
class ReconciliationService
{
    public function __construct(
        private readonly ShippingService $shipping,
        private readonly FinanceService $finance,
        private readonly RiderDay $days,
    ) {}

    /**
     * Scan one parcel back as Returned or Rescheduled. It must be this rider's, given to them
     * on $day, and still out for delivery.
     *
     * @return array{ok: bool, result: string, message: string, unit: ?StockUnit}
     */
    public function scan(User $rider, string $day, string $rawCode, StockUnitStatus $to, User $admin): array
    {
        $code = mb_substr(strtoupper(trim($rawCode)), 0, 64);
        $label = $to === StockUnitStatus::Returned ? 'Returned' : 'Rescheduled';

        return DB::transaction(function () use ($rider, $day, $code, $to, $admin, $label) {
            $found = $code === '' ? null : StockUnit::findByCode($code);
            $unit = $found ? StockUnit::whereKey($found->id)->lockForUpdate()->with('rider:id,name')->first() : null;
            $fail = fn (string $result, string $message) => ['ok' => false, 'result' => $result, 'message' => $message, 'unit' => $unit];

            if (! $unit || ! $unit->isOrder()) {
                return $fail('not_found', $code === '' ? 'Scan a barcode.' : "No parcel found for {$code}.");
            }
            if ((int) $unit->rider_id !== $rider->id) {
                return $fail('wrong_rider', "{$unit->unit_code} is not {$rider->name}'s parcel".($unit->rider ? " (it is with {$unit->rider->name})" : '').'. Nothing changed.');
            }
            if (! $this->days->parcels($rider->id, $day)->whereKey($unit->id)->exists()) {
                return $fail('wrong_day', "{$unit->unit_code} was given to {$rider->name} on {$unit->assigned_at?->local()->format('d M Y')}, not on the selected date. Nothing changed.");
            }
            if ($unit->status === $to) {
                return $fail('duplicate', "{$unit->unit_code} is already {$label}. Nothing changed.");
            }
            if ($unit->status !== StockUnitStatus::Shipping) {
                return $fail('invalid_status', "{$unit->unit_code} is {$unit->status->label()}, not out for delivery, so it can't be marked {$label}.");
            }

            $r = $this->shipping->scan($code, $to, $admin, StockUnitStatus::Shipping);
            $ok = $r['result'] === StockScanResult::Ok;

            return ['ok' => $ok, 'result' => $r['result']->value, 'message' => $ok ? "{$unit->unit_code} ({$unit->customer_name}, COD Rs ".number_format((float) $unit->cod_amount, 2).") marked {$label}." : $r['message'], 'unit' => $r['unit']];
        });
    }

    /**
     * Confirm the parcels still out for this rider and day as Delivered, and record the cash COD
     * (the COD stored on each parcel) for every delivered parcel of the day that has none yet.
     * Parcels the rider already recorded keep their own collection. All or nothing.
     *
     * @return array{delivered: int, recorded: int}
     */
    public function confirmDelivered(User $rider, string $day, User $admin, int $expectedPending): array
    {
        return DB::transaction(function () use ($rider, $day, $admin, $expectedPending) {
            $pending = $this->days->parcels($rider->id, $day)->where('status', StockUnitStatus::Shipping->value)->lockForUpdate()->pluck('id')->all();
            if (count($pending) !== $expectedPending) {
                throw ValidationException::withMessages(['confirm' => 'The parcels changed since the page loaded (another scan?). Nothing was confirmed; check the list and try again.']);
            }
            $delivered = $pending ? $this->shipping->markDelivered($pending, $admin) : 0;

            $recorded = 0;
            $units = $this->days->parcels($rider->id, $day)->where('status', StockUnitStatus::Delivered->value)
                ->whereNotIn('id', CodCollection::whereNotNull('active_key')->select('stock_unit_id'))->get();
            foreach ($units as $unit) {
                $this->finance->recordCollection($unit, (string) $unit->cod_amount, CollectionMethod::Cash, $admin, null, 'Cash COD confirmed at daily reconciliation');
                $recorded++;
            }

            return ['delivered' => $delivered, 'recorded' => $recorded];
        });
    }
}

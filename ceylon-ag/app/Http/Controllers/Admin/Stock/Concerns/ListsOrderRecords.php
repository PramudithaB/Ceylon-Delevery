<?php

namespace App\Http\Controllers\Admin\Stock\Concerns;

use App\Enums\StockUnitStatus;
use App\Models\StockImportBatch;
use App\Models\StockUnit;
use App\Models\User;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The record lists of In Warehouse and Shipping: order records in one status, with
 * search (barcode, Item ID, Waybill ID, order number, customer, phone), city and date filters.
 */
trait ListsOrderRecords
{
    private function listFilters(Request $request): array
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'batch' => ['nullable', 'string', 'max:30'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'rider' => ['nullable', 'integer'],
        ]);

        return array_filter($data, fn ($v) => $v !== null && $v !== '');
    }

    /** @param  string  $dateColumn  printed_at (In Warehouse) or shipped_at (Shipping) */
    private function listQuery(StockUnitStatus $status, array $f, string $dateColumn): Builder
    {
        return StockUnit::query()
            ->where('status', $status->value)
            ->whereNotNull('order_number') // order records (Bulk Order Entry and the order API)
            ->when($f['q'] ?? null, function (Builder $q, string $term) {
                $code = strtoupper(trim($term));
                $like = '%'.addcslashes(trim($term), '%_\\').'%';
                $digits = preg_replace('/\D+/', '', $term);
                $q->where(fn (Builder $w) => $w->where('barcode', $code)->orWhere('unit_code', $code)->orWhere('waybill_code', $code)
                    ->orWhere('order_number', trim($term))
                    ->orWhere('customer_name', 'like', $like)
                    ->orWhere('city', 'like', addcslashes(trim($term), '%_\\'))
                    ->when(strlen($digits) >= 6, fn ($w) => $w->orWhere('customer_phone', 'like', '%'.substr($digits, -9).'%')->orWhere('customer_phone_2', 'like', '%'.substr($digits, -9).'%')));
            })
            ->when($f['city'] ?? null, fn ($q, $city) => $q->where('city', $city))
            ->when($f['rider'] ?? null, fn ($q, $rider) => $q->where('rider_id', $rider))
            ->when($f['batch'] ?? null, fn ($q, $code) => $q->whereIn('stock_import_batch_id', StockImportBatch::where('batch_code', strtoupper($code))->select('id')))
            ->when($f['from'] ?? null, fn ($q, $d) => $q->where($dateColumn, '>=', LocalTime::startOfDay($d)))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->where($dateColumn, '<', LocalTime::dayRange($d)[1]))
            ->orderByDesc($dateColumn)->orderByDesc('id');
    }

    /** Riders for the Rider filter: everyone who has ever been a rider (deactivated ones too, for old parcels). */
    private function riderOptions(): Collection
    {
        return User::deliveryMen()->where('status', User::STATUS_APPROVED)->orderBy('name')->get(['id', 'name', 'is_active']);
    }

    /** @return list<string> cities that have records in this status, for the City filter */
    private function citiesIn(StockUnitStatus $status): array
    {
        return StockUnit::where('status', $status->value)->whereNotNull('city')->distinct()->orderBy('city')->pluck('city')->all();
    }
}

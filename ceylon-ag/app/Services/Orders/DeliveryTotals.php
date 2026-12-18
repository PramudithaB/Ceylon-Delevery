<?php

namespace App\Services\Orders;

use App\Enums\StockUnitStatus;
use App\Models\StockUnit;
use App\Support\LocalTime;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Dashboard figures for order parcels, read from the database on every request (never stored).
 *
 * Delivered COD = SUM(cod_amount) of parcels whose current status is DELIVERED. A parcel has one
 * status at a time and can be marked Delivered only once, so each counts once; Shipping,
 * Returned and Rescheduled parcels, parcels without a confirmed label print and deleted
 * records are not included.
 */
class DeliveryTotals
{
    /** @return array{delivered: int, delivered_cod: string, today: int, today_cod: string, returned: int, rescheduled: int, shipping: int} */
    public function get(): array
    {
        $byStatus = $this->parcels()
            ->whereIn('status', [StockUnitStatus::Delivered->value, StockUnitStatus::Returned->value, StockUnitStatus::Rescheduled->value, StockUnitStatus::Shipping->value])
            ->groupBy('status')
            ->select('status', DB::raw('COUNT(*) as parcels'), DB::raw('COALESCE(SUM(cod_amount), 0) as cod'))
            ->toBase()->get()->keyBy('status');

        $today = $this->parcels()->where('status', StockUnitStatus::Delivered->value)->where('delivered_at', '>=', LocalTime::today())
            ->selectRaw('COUNT(*) as parcels, COALESCE(SUM(cod_amount), 0) as cod')->toBase()->first();

        $count = fn (StockUnitStatus $s) => (int) ($byStatus[$s->value]->parcels ?? 0);

        return [
            'delivered' => $count(StockUnitStatus::Delivered),
            'delivered_cod' => $this->decimal($byStatus[StockUnitStatus::Delivered->value]->cod ?? '0'),
            'today' => (int) ($today->parcels ?? 0),
            'today_cod' => $this->decimal($today->cod ?? '0'),
            'returned' => $count(StockUnitStatus::Returned),
            'rescheduled' => $count(StockUnitStatus::Rescheduled),
            'shipping' => $count(StockUnitStatus::Shipping),
        ];
    }

    /** The database's SUM as an exact "1234.50" string (MySQL gives a decimal string, SQLite a number). */
    private function decimal(string|int|float|null $sum): string
    {
        return Money::fromCents(Money::toCents(is_float($sum) ? number_format($sum, 2, '.', '') : $sum));
    }

    /** Order parcels whose label print an Admin confirmed (deleted records are left out by SoftDeletes). */
    private function parcels()
    {
        return StockUnit::query()->whereNotNull('order_number')->whereNotNull('printed_at');
    }
}

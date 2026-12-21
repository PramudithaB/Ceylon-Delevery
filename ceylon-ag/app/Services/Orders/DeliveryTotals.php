<?php

namespace App\Services\Orders;

use App\Enums\StockUnitStatus;
use App\Models\StockUnit;
use App\Support\LocalTime;
use App\Support\Money;
use Carbon\CarbonInterface;

/**
 * Dashboard figures for order parcels, read from the database on every request (never stored).
 *
 * Delivered COD = SUM(cod_amount) of parcels whose current status is DELIVERED. A parcel has one
 * status at a time and can be marked Delivered only once, so each counts once; Shipping,
 * Returned and Rescheduled parcels, parcels without a confirmed label print and deleted
 * records are not included.
 *
 * With a date range [$from, $to) (UTC instants of Sri Lanka days), each figure uses the date of
 * its own event: Delivered by delivered_at, Returned by returned_at, Rescheduled by
 * rescheduled_at, Shipping by shipped_at (sent out in the range and still out). The parcel must
 * still be in that status, so a parcel is counted in one place only. Without a range: all time.
 */
class DeliveryTotals
{
    private const EVENT_COLUMN = [
        'delivered' => 'delivered_at',
        'returned' => 'returned_at',
        'rescheduled' => 'rescheduled_at',
        'shipping' => 'shipped_at',
    ];

    /** @return array{delivered: int, delivered_cod: string, today: int, today_cod: string, returned: int, rescheduled: int, shipping: int, shipping_now: int} */
    public function get(?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $out = [];
        foreach (self::EVENT_COLUMN as $status => $column) {
            $row = $this->parcels()->where('status', $status)
                ->when($from, fn ($q) => $q->where($column, '>=', $from))
                ->when($to, fn ($q) => $q->where($column, '<', $to))
                ->selectRaw('COUNT(*) as parcels, COALESCE(SUM(cod_amount), 0) as cod')->toBase()->first();
            $out[$status] = (int) ($row->parcels ?? 0);
            if ($status === 'delivered') {
                $out['delivered_cod'] = $this->decimal($row->cod ?? '0');
            }
        }

        $today = $this->parcels()->where('status', StockUnitStatus::Delivered->value)->where('delivered_at', '>=', LocalTime::today())
            ->selectRaw('COUNT(*) as parcels, COALESCE(SUM(cod_amount), 0) as cod')->toBase()->first();

        return [
            'delivered' => $out['delivered'],
            'delivered_cod' => $out['delivered_cod'],
            'today' => (int) ($today->parcels ?? 0),
            'today_cod' => $this->decimal($today->cod ?? '0'),
            'returned' => $out['returned'],
            'rescheduled' => $out['rescheduled'],
            'shipping' => $out['shipping'],
            // Out with riders right now, whenever they were sent.
            'shipping_now' => $from || $to ? $this->parcels()->where('status', StockUnitStatus::Shipping->value)->count() : $out['shipping'],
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

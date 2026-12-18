<?php

namespace App\Services\Riders;

use App\Enums\StockUnitStatus;
use App\Models\RiderAssignment;
use App\Models\StockUnit;
use App\Support\LocalTime;
use Carbon\CarbonInterface;

/**
 * Parcel counts per rider, from the parcels themselves.
 *
 * "Current" counts use each parcel's status now, so a parcel is counted once, in one place.
 * "Today" counts use the time of that status (delivered_at, returned_at, rescheduled_at) or,
 * for assignments, rider_assignments (history), so a reassigned parcel counts for both riders
 * on the day it was assigned to each.
 */
class RiderStats
{
    /**
     * @param  list<int>|null  $riderIds
     * @return array<int, array{shipping: int, delivered: int, returned: int, rescheduled: int}>
     */
    public function current(?array $riderIds = null): array
    {
        $rows = StockUnit::query()->whereNotNull('order_number')->whereNotNull('rider_id')
            ->when($riderIds !== null, fn ($q) => $q->whereIn('rider_id', $riderIds ?: [0]))
            ->whereIn('status', [StockUnitStatus::Shipping->value, StockUnitStatus::Delivered->value, StockUnitStatus::Returned->value, StockUnitStatus::Rescheduled->value])
            ->selectRaw('rider_id, status, COUNT(*) as n')->groupBy('rider_id', 'status')->get();

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->rider_id] ??= ['shipping' => 0, 'delivered' => 0, 'returned' => 0, 'rescheduled' => 0];
            $out[(int) $row->rider_id][$row->status->value] = (int) $row->n;
        }

        return $out;
    }

    /**
     * What happened on one day (Sri Lanka time), per rider.
     *
     * @return array<int, array{assigned: int, delivered: int, returned: int, rescheduled: int, pending: int}>
     */
    public function day(CarbonInterface $day, ?array $riderIds = null): array
    {
        [$from, $to] = LocalTime::dayRange($day); // the Sri Lanka day, as UTC instants

        return $this->range($from, $to, $riderIds);
    }

    /**
     * What happened between $from (inclusive) and $to (exclusive), per rider. Delivered, returned
     * and rescheduled use the time of that status, so each parcel counts once, by what it is now.
     * Pending is always "out with the rider right now".
     *
     * @return array<int, array{assigned: int, delivered: int, returned: int, rescheduled: int, pending: int}>
     */
    public function range(CarbonInterface $from, CarbonInterface $to, ?array $riderIds = null): array
    {
        $only = fn ($q) => $q->when($riderIds !== null, fn ($q) => $q->whereIn('rider_id', $riderIds ?: [0]));
        $out = [];
        $put = function ($rows, string $key) use (&$out) {
            foreach ($rows as $riderId => $n) {
                $out[(int) $riderId] ??= ['assigned' => 0, 'delivered' => 0, 'returned' => 0, 'rescheduled' => 0, 'pending' => 0];
                $out[(int) $riderId][$key] = (int) $n;
            }
        };

        $put($only(RiderAssignment::query())->whereBetween('assigned_at', [$from, $to->copy()->subSecond()])
            ->selectRaw('rider_id, COUNT(DISTINCT stock_unit_id) as n')->groupBy('rider_id')->pluck('n', 'rider_id'), 'assigned');

        foreach (['delivered' => 'delivered_at', 'returned' => 'returned_at', 'rescheduled' => 'rescheduled_at'] as $status => $column) {
            $put($only(StockUnit::query())->whereNotNull('order_number')->where('status', $status)
                ->where($column, '>=', $from)->where($column, '<', $to)
                ->selectRaw('rider_id, COUNT(*) as n')->groupBy('rider_id')->pluck('n', 'rider_id'), $status);
        }

        // Pending = out for delivery with the rider right now.
        $put($only(StockUnit::query())->whereNotNull('order_number')->where('status', StockUnitStatus::Shipping->value)->whereNotNull('rider_id')
            ->selectRaw('rider_id, COUNT(*) as n')->groupBy('rider_id')->pluck('n', 'rider_id'), 'pending');

        return $out;
    }
}

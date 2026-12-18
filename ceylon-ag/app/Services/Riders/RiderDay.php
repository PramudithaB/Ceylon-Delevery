<?php

namespace App\Services\Riders;

use App\Enums\CollectionStatus;
use App\Enums\StockUnitStatus;
use App\Models\CodCollection;
use App\Models\RiderSettlement;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\Finance\FinanceCalculator;
use App\Support\LocalTime;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * One rider's day: the parcels given to them on that date (Sri Lanka time) and what became
 * of each, the COD of the delivered ones, the cash they collected, what they handed over
 * for that day, and what is still due.
 *
 * "Given on that date" is the parcel's current assignment (assigned_at). A reassigned or
 * re-shipped parcel moves to its new rider and day, so it is never counted twice. Every
 * figure comes from the parcels', collections' and handovers' own records.
 */
class RiderDay
{
    /** Parcels currently assigned to $rider, assigned on $day. */
    public function parcels(int $riderId, string $day): Builder
    {
        [$from, $to] = LocalTime::dayRange($day);

        return StockUnit::where('rider_id', $riderId)->whereNotNull('order_number')
            ->where('assigned_at', '>=', $from)->where('assigned_at', '<', $to);
    }

    /**
     * @return array{rider: User, day: string, assigned: int, pending: int, delivered: int, returned: int, rescheduled: int,
     *     assigned_cod: string, delivered_cod: string, cash_collected: string, paid_direct: string, not_recorded: int,
     *     handed: string, handovers: int, due: string, status: array{key: string, label: string, color: string}}
     */
    public function summary(User $rider, string $day): array
    {
        $counts = $this->parcels($rider->id, $day)->selectRaw('status, COUNT(*) as n, SUM(cod_amount) as cod')->groupBy('status')->get()->keyBy(fn ($r) => $r->status->value);
        $n = fn (StockUnitStatus $s) => (int) ($counts[$s->value]->n ?? 0);
        $deliveredIds = $this->parcels($rider->id, $day)->where('status', StockUnitStatus::Delivered->value)->pluck('id');

        // Money for this day's delivered parcels, from their active COD collections.
        $active = CodCollection::whereIn('stock_unit_id', $deliveredIds->all() ?: [0])->whereNotNull('active_key');
        $cash = FinanceCalculator::cents((clone $active)->where('status', CollectionStatus::Collected->value)->sum('collected_amount'));
        $direct = FinanceCalculator::cents((clone $active)->whereIn('status', [CollectionStatus::PendingVerification->value, CollectionStatus::Verified->value])->sum('collected_amount'));
        $recorded = (clone $active)->distinct()->count('stock_unit_id');

        $handed = RiderSettlement::received()->where('rider_id', $rider->id)->whereDate('for_date', $day);
        $handedCents = FinanceCalculator::cents((clone $handed)->sum('amount'));
        $due = $cash - $handedCents;

        return [
            'rider' => $rider,
            'day' => $day,
            'assigned' => (int) $counts->sum('n'),
            'pending' => $n(StockUnitStatus::Shipping),
            'delivered' => $n(StockUnitStatus::Delivered),
            'returned' => $n(StockUnitStatus::Returned),
            'rescheduled' => $n(StockUnitStatus::Rescheduled),
            'assigned_cod' => Money::fromCents(FinanceCalculator::cents($counts->sum(fn ($r) => (float) $r->cod))),
            // Only Delivered parcels, at the COD stored on each parcel.
            'delivered_cod' => Money::fromCents(FinanceCalculator::cents($counts[StockUnitStatus::Delivered->value]->cod ?? 0)),
            'cash_collected' => Money::fromCents($cash),
            'paid_direct' => Money::fromCents($direct), // LankaQR, bank or card: paid to the company, not owed by the rider
            'not_recorded' => $deliveredIds->count() - $recorded, // delivered, but no COD collection recorded yet
            'handed' => Money::fromCents($handedCents),
            'handovers' => (clone $handed)->count(),
            'due' => Money::fromCents(max(0, $due)),
            'status' => FinanceCalculator::paymentStatus($due, $handedCents, $cash),
        ];
    }

    /** The Sri Lanka date given, or today; never a future date. */
    public static function day(?string $value): string
    {
        $today = LocalTime::date();
        if (! $value || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return $today;
        }
        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $value, LocalTime::tz());

        return $parsed && $parsed->toDateString() === $value && $value <= $today ? $value : $today;
    }
}

<?php

namespace App\Services\Finance;

use App\Enums\CollectionMethod;
use App\Enums\CollectionStatus;
use App\Enums\StockUnitStatus;
use App\Models\CodCollection;
use App\Models\RiderAdjustment;
use App\Models\RiderSettlement;
use App\Models\StockUnit;
use App\Models\User;
use App\Support\Money;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Every finance figure, calculated from the records each time (never stored as a total).
 * Sums are taken in SQL and handled in whole cents, so nothing is rounded twice.
 *
 * Three separate kinds of money:
 *   Expected COD     COD of parcels that are Delivered (Returned / Rescheduled never count)
 *   Collected        customer payments: cash/other with the rider, or LankaQR/bank/card once an Admin verified it
 *   Settled          money a rider handed over to the company (received, not voided)
 *
 * What a rider owes = cash/other they collected + adjustments − settlements.
 * LankaQR, bank and card payments go to the company's account, so the rider never owes them.
 */
class FinanceCalculator
{
    /** Delivered order parcels (whose label printing was confirmed, so never a draft). */
    public function deliveredParcels(?CarbonInterface $from = null, ?CarbonInterface $to = null): Builder
    {
        return StockUnit::query()->whereNotNull('order_number')->whereNotNull('printed_at')
            ->where('status', StockUnitStatus::Delivered->value)
            ->when($from, fn ($q) => $q->where('delivered_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('delivered_at', '<', $to));
    }

    public function collections(?CarbonInterface $from = null, ?CarbonInterface $to = null): Builder
    {
        return CodCollection::query()
            ->when($from, fn ($q) => $q->where('collected_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('collected_at', '<', $to));
    }

    public function settlements(?CarbonInterface $from = null, ?CarbonInterface $to = null): Builder
    {
        return RiderSettlement::received()
            ->when($from, fn ($q) => $q->where('received_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('received_at', '<', $to));
    }

    /**
     * The Finance overview, for all time or a period.
     *
     * @return array<string, string|int> money as "1234.50" strings
     */
    public function overview(?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $delivered = $this->deliveredParcels($from, $to);
        $expected = self::cents((clone $delivered)->sum('cod_amount'));

        // Delivered parcels with COD whose payment is not collected (or not verified) yet.
        $uncollected = (clone $delivered)->where('cod_amount', '>', 0)
            ->whereDoesntHave('codCollections', fn ($q) => $q->whereNotNull('active_key')->whereIn('status', CollectionStatus::countingValues()));

        $byMethod = array_fill_keys(CollectionMethod::values(), 0);
        foreach ($this->collections($from, $to)->counting()->selectRaw('payment_method, SUM(collected_amount) as total')->groupBy('payment_method')->get() as $row) {
            $byMethod[$row->payment_method instanceof CollectionMethod ? $row->payment_method->value : $row->payment_method] = self::cents($row->total);
        }
        $collected = array_sum($byMethod);

        $settled = self::cents($this->settlements($from, $to)->sum('amount'));
        $balances = $this->riderBalances();
        $due = array_sum(array_map(fn ($b) => max(0, $b['balance']), $balances));

        return [
            'delivered_count' => (clone $delivered)->count(),
            'expected' => Money::fromCents($expected),
            'collected' => Money::fromCents($collected),
            'outstanding' => Money::fromCents(self::cents((clone $uncollected)->sum('cod_amount'))),
            'outstanding_count' => (clone $uncollected)->count(),
            'cash' => Money::fromCents($byMethod[CollectionMethod::Cash->value]),
            'lankaqr' => Money::fromCents($byMethod[CollectionMethod::LankaQr->value]),
            'bank_transfer' => Money::fromCents($byMethod[CollectionMethod::BankTransfer->value]),
            'card' => Money::fromCents($byMethod[CollectionMethod::Card->value]),
            'other' => Money::fromCents($byMethod[CollectionMethod::Other->value]),
            'settled' => Money::fromCents($settled),
            'due_from_riders' => Money::fromCents($due), // always now: a balance has no period
            'pending_verification' => Money::fromCents(self::cents($this->collections($from, $to)->where('status', CollectionStatus::PendingVerification->value)->sum('collected_amount'))),
            'pending_verification_count' => $this->collections($from, $to)->where('status', CollectionStatus::PendingVerification->value)->count(),
            'differences_count' => $this->collections($from, $to)->where('review_status', 'pending')->whereNotNull('active_key')->count(),
        ];
    }

    /**
     * What each rider owes now, in cents.
     *
     * @param  list<int>|null  $riderIds  null: every rider with any money record
     * @return array<int, array{held: int, collected: int, adjustments: int, settled: int, balance: int}>
     */
    public function riderBalances(?array $riderIds = null, ?CarbonInterface $until = null): array
    {
        $scope = fn ($q, string $col) => $q->when($riderIds !== null, fn ($q) => $q->whereIn('rider_id', $riderIds ?: [0]))
            ->when($until, fn ($q) => $q->where($col, '<', $until))->groupBy('rider_id');

        $held = $scope(CodCollection::where('status', CollectionStatus::Collected->value), 'collected_at')->selectRaw('rider_id, SUM(collected_amount) as total')->pluck('total', 'rider_id');
        $collected = $scope(CodCollection::query()->counting(), 'collected_at')->selectRaw('rider_id, SUM(collected_amount) as total')->pluck('total', 'rider_id');
        $adjustments = $scope(RiderAdjustment::query(), 'created_at')->selectRaw('rider_id, SUM(amount) as total')->pluck('total', 'rider_id');
        $settled = $scope(RiderSettlement::received(), 'received_at')->selectRaw('rider_id, SUM(amount) as total')->pluck('total', 'rider_id');

        $ids = $riderIds ?? collect([$held, $collected, $adjustments, $settled])->flatMap->keys()->unique()->filter()->values()->all();
        $out = [];
        foreach ($ids as $id) {
            $h = self::cents($held[$id] ?? 0);
            $a = self::cents($adjustments[$id] ?? 0);
            $s = self::cents($settled[$id] ?? 0);
            $out[(int) $id] = ['held' => $h, 'collected' => self::cents($collected[$id] ?? 0), 'adjustments' => $a, 'settled' => $s, 'balance' => $h + $a - $s];
        }

        return $out;
    }

    public function riderBalance(int $riderId): int
    {
        return $this->riderBalances([$riderId])[$riderId]['balance'];
    }

    /**
     * Delivered parcels and their expected COD per rider (the rider responsible for each parcel).
     *
     * @return array<int, array{count: int, expected: int}>
     */
    public function riderDelivered(?array $riderIds = null, ?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $rows = $this->deliveredParcels($from, $to)->whereNotNull('rider_id')
            ->when($riderIds !== null, fn ($q) => $q->whereIn('rider_id', $riderIds ?: [0]))
            ->selectRaw('rider_id, COUNT(*) as n, SUM(cod_amount) as total')->groupBy('rider_id')->get();

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->rider_id] = ['count' => (int) $row->n, 'expected' => self::cents($row->total)];
        }

        return $out;
    }

    /**
     * Payment status of what a rider owes the company, from their real records:
     * Pending (owes money, has handed nothing over towards it), Partially Paid (owes money,
     * has handed some over), Fully Paid (owes nothing). Nothing collected yet: "Nothing due".
     *
     * @return array{key: string, label: string, color: string}
     */
    public static function paymentStatus(int $balance, int $settled, int $held): array
    {
        return match (true) {
            $balance > 0 && $settled > 0 => ['key' => 'partial', 'label' => 'Partially Paid', 'color' => 'warning'],
            $balance > 0 => ['key' => 'pending', 'label' => 'Pending', 'color' => 'danger'],
            $held > 0 || $settled > 0 => ['key' => 'paid', 'label' => 'Fully Paid', 'color' => 'success'],
            default => ['key' => 'none', 'label' => 'Nothing due', 'color' => 'secondary'],
        };
    }

    /**
     * For Rider Payment: each active, approved Delivery Man (or the one rider asked for) with
     * cash COD collected from customers, handed over so far, adjustments, what is still to
     * hand over, and the payment status. All amounts are strings ("1234.50").
     *
     * @return Collection<int, array{id: int, name: string, active: bool, collected: string, settled: string, adjustments: string, balance: string, handovers: int, last: ?string, status: array}>
     */
    public function handoverRiders(?int $riderId = null): Collection
    {
        $riders = User::deliveryMen()->where('status', User::STATUS_APPROVED)
            ->when($riderId, fn ($q) => $q->whereKey($riderId), fn ($q) => $q->where('is_active', true))
            ->orderBy('name')->get(['id', 'name', 'is_active']);
        $balances = $this->riderBalances($riders->pluck('id')->all());
        $stats = RiderSettlement::received()->whereIn('rider_id', $riders->pluck('id')->all() ?: [0])
            ->selectRaw('rider_id, COUNT(*) as n, MAX(received_at) as last')->groupBy('rider_id')->get()->keyBy('rider_id');

        return $riders->map(function ($r) use ($balances, $stats) {
            $b = $balances[$r->id];
            $last = $stats[$r->id]->last ?? null;

            return [
                'id' => $r->id, 'name' => $r->name, 'active' => (bool) $r->is_active,
                'collected' => Money::fromCents($b['held']), 'settled' => Money::fromCents($b['settled']),
                'adjustments' => Money::fromCents($b['adjustments']), 'balance' => Money::fromCents($b['balance']),
                'handovers' => (int) ($stats[$r->id]->n ?? 0),
                'last' => $last ? Carbon::parse($last)->local()->format('d M Y, h:i A') : null,
                'status' => self::paymentStatus($b['balance'], $b['settled'], $b['held']),
            ];
        })->values();
    }

    /** A SQL SUM (string, int, float or null) as cents. */
    public static function cents(mixed $sum): int
    {
        if ($sum === null) {
            return 0;
        }

        return Money::toCents(is_float($sum) ? number_format($sum, 2, '.', '') : (string) $sum);
    }
}

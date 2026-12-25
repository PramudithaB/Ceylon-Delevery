<?php

namespace App\Services\Finance;

use App\Enums\CollectionMethod;
use App\Enums\CollectionStatus;
use App\Enums\StockUnitStatus;
use App\Models\RiderSettlement;
use App\Models\StockUnit;
use App\Models\User;
use App\Support\Filters\Period;
use App\Support\LocalTime;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Finance reports. Each report is a header row plus rows: either a summary (an array) or a
 * detail query (paginated on screen, streamed in chunks for CSV). Figures come from the same
 * FinanceCalculator rules as the Finance page.
 */
class FinanceReports
{
    public const TYPES = [
        'summary' => 'Collections summary (daily / weekly / monthly)',
        'riders' => 'Rider-wise',
        'methods' => 'Payment methods',
        'outstanding' => 'Outstanding balances (riders)',
        'uncollected' => 'Delivered COD not collected',
        'delivered' => 'Delivered COD parcels',
        'outcomes' => 'Returns and reschedules',
        'settlements' => 'Settlements',
    ];

    public function __construct(private readonly FinanceCalculator $finance) {}

    /**
     * @param  array{rider?: int, method?: string, group?: string}  $f
     * @return array{columns: list<string>, money: list<int>, rows?: list<array>, query?: Builder, map?: \Closure}
     */
    public function build(string $type, Period $period, array $f): array
    {
        return match ($type) {
            'riders' => $this->riders($period, $f),
            'methods' => $this->methods($period, $f),
            'outstanding' => $this->outstanding($period, $f),
            'uncollected' => $this->uncollected($period, $f),
            'delivered' => $this->delivered($period, $f),
            'outcomes' => $this->outcomes($period, $f),
            'settlements' => $this->settlements($period, $f),
            default => $this->summary($period, $f),
        };
    }

    private function summary(Period $period, array $f): array
    {
        $group = in_array($f['group'] ?? null, ['day', 'week', 'month'], true) ? $f['group'] : 'day';
        $bucket = fn (string $day) => match ($group) {
            'week' => CarbonImmutable::parse($day)->startOfWeek()->format('Y-m-d').' (week)',
            'month' => CarbonImmutable::parse($day)->format('Y-m'),
            default => $day,
        };
        $rows = [];
        $add = function ($query, string $dateColumn, string $sumColumn, string $countKey, string $sumKey) use (&$rows, $bucket, $f) {
            $query->when($f['rider'] ?? null, fn ($q, $r) => $q->where('rider_id', $r))
                ->selectRaw(LocalTime::dateSql($dateColumn)." as day, COUNT(*) as n, SUM({$sumColumn}) as total")->groupBy('day')->get()
                ->each(function ($r) use (&$rows, $bucket, $countKey, $sumKey) {
                    $k = $bucket((string) $r->day);
                    $rows[$k] ??= ['period' => $k, 'delivered' => 0, 'expected' => 0, 'collections' => 0, 'collected' => 0, 'pending' => 0, 'settled' => 0];
                    if ($countKey) {
                        $rows[$k][$countKey] += (int) $r->n;
                    }
                    $rows[$k][$sumKey] += FinanceCalculator::cents($r->total);
                });
        };
        $add($this->finance->deliveredParcels($period->from, $period->to), 'delivered_at', 'cod_amount', 'delivered', 'expected');
        $add($this->finance->collections($period->from, $period->to)->counting()->when($f['method'] ?? null, fn ($q, $m) => $q->where('payment_method', $m)), 'collected_at', 'collected_amount', 'collections', 'collected');
        $add($this->finance->collections($period->from, $period->to)->where('status', CollectionStatus::PendingVerification->value), 'collected_at', 'collected_amount', '', 'pending');
        $add($this->finance->settlements($period->from, $period->to), 'received_at', 'amount', '', 'settled');
        krsort($rows);

        return [
            'columns' => [ucfirst($group), 'Delivered parcels', 'Expected COD', 'Collections', 'Collected', 'Awaiting verification', 'Handed over by riders'],
            'money' => [2, 4, 5, 6],
            'rows' => array_map(fn ($r) => [$r['period'], $r['delivered'], $r['expected'], $r['collections'], $r['collected'], $r['pending'], $r['settled']], array_values($rows)),
        ];
    }

    private function riders(Period $period, array $f): array
    {
        // Approved riders, plus former riders (now Admin, or waiting for approval again) with records.
        $riders = User::query()->where(fn ($q) => $q->where(fn ($q) => $q->deliveryMen()->where('status', User::STATUS_APPROVED))
            ->orWhere(fn ($q) => $q->where('status', '!=', User::STATUS_REJECTED)->withRiderRecords()))->when($f['rider'] ?? null, fn ($q, $r) => $q->whereKey($r))->orderBy('name')->get(['id', 'name', 'phone']);
        $ids = $riders->pluck('id')->all();
        $delivered = $this->finance->riderDelivered($ids, $period->from, $period->to);
        $balances = $this->finance->riderBalances($ids);
        $sum = fn ($q, $col) => $q->whereIn('rider_id', $ids ?: [0])->selectRaw("rider_id, SUM({$col}) as t")->groupBy('rider_id')->pluck('t', 'rider_id');
        $collected = $sum($this->finance->collections($period->from, $period->to)->counting(), 'collected_amount');
        $settled = $sum($this->finance->settlements($period->from, $period->to), 'amount');
        $outcomes = StockUnit::whereIn('rider_id', $ids ?: [0])->whereIn('status', [StockUnitStatus::Returned->value, StockUnitStatus::Rescheduled->value])
            ->when($period->from, fn ($q, $d) => $q->where('updated_at', '>=', $d))->when($period->to, fn ($q, $d) => $q->where('updated_at', '<', $d))
            ->selectRaw('rider_id, status, COUNT(*) as n')->groupBy('rider_id', 'status')->get()->groupBy('rider_id');

        return [
            'columns' => ['Rider', 'Phone', 'Delivered parcels', 'Expected COD', 'Collected', 'Handed over', 'Returned', 'Rescheduled', 'Owes now'],
            'money' => [3, 4, 5, 8],
            'rows' => $riders->map(fn ($r) => [
                $r->name, $r->phone, $delivered[$r->id]['count'] ?? 0, $delivered[$r->id]['expected'] ?? 0,
                FinanceCalculator::cents($collected[$r->id] ?? 0), FinanceCalculator::cents($settled[$r->id] ?? 0),
                (int) ($outcomes[$r->id] ?? collect())->firstWhere('status', StockUnitStatus::Returned)?->n,
                (int) ($outcomes[$r->id] ?? collect())->firstWhere('status', StockUnitStatus::Rescheduled)?->n,
                $balances[$r->id]['balance'] ?? 0,
            ])->all(),
        ];
    }

    private function methods(Period $period, array $f): array
    {
        $base = fn () => $this->finance->collections($period->from, $period->to)->when($f['rider'] ?? null, fn ($q, $r) => $q->where('rider_id', $r));
        $counting = $base()->counting()->selectRaw('payment_method, COUNT(*) as n, SUM(collected_amount) as t')->groupBy('payment_method')->get()->keyBy(fn ($r) => $r->payment_method->value);
        $pending = $base()->where('status', CollectionStatus::PendingVerification->value)->selectRaw('payment_method, COUNT(*) as n, SUM(collected_amount) as t')->groupBy('payment_method')->get()->keyBy(fn ($r) => $r->payment_method->value);

        return [
            'columns' => ['Payment method', 'Collections', 'Collected', 'Awaiting verification (count)', 'Awaiting verification'],
            'money' => [2, 4],
            'rows' => array_map(fn (CollectionMethod $m) => [
                $m->label(), (int) ($counting[$m->value]->n ?? 0), FinanceCalculator::cents($counting[$m->value]->t ?? 0),
                (int) ($pending[$m->value]->n ?? 0), FinanceCalculator::cents($pending[$m->value]->t ?? 0),
            ], CollectionMethod::cases()),
        ];
    }

    /** What each rider owed at the end of the period (or now): every record dated before then. */
    private function outstanding(Period $period, array $f): array
    {
        $riders = User::query()->where(fn ($q) => $q->deliveryMen()->orWhere(fn ($q) => $q->withRiderRecords()))->when($f['rider'] ?? null, fn ($q, $r) => $q->whereKey($r))->orderBy('name')->get(['id', 'name', 'phone', 'is_active'])->keyBy('id');
        $balances = $this->finance->riderBalances($riders->keys()->all(), $period->to);

        return [
            'columns' => ['Rider', 'Phone', 'Account', 'Cash collected', 'Adjustments', 'Handed over', $period->to ? 'Owed at '.$period->lastDay()->format('d M Y') : 'Owes now'],
            'money' => [3, 4, 5, 6],
            'rows' => collect($balances)->filter(fn ($b) => $b['balance'] !== 0)->sortByDesc('balance')
                ->map(fn ($b, $id) => [$riders[$id]->name, $riders[$id]->phone, $riders[$id]->is_active ? 'Active' : 'Deactivated', $b['held'], $b['adjustments'], $b['settled'], $b['balance']])->values()->all(),
        ];
    }

    private function uncollected(Period $period, array $f): array
    {
        return $this->parcelReport(
            $this->finance->deliveredParcels($period->from, $period->to)->where('cod_amount', '>', 0)
                ->whereDoesntHave('codCollections', fn ($q) => $q->whereNotNull('active_key')->whereIn('status', CollectionStatus::countingValues()))
                ->when($f['rider'] ?? null, fn ($q, $r) => $q->where('rider_id', $r))->latest('delivered_at'),
            ['Delivered', 'COD'],
            fn (StockUnit $u) => [$u->delivered_at?->local()->format('Y-m-d H:i'), Money::toCents($u->cod_amount)],
            [8],
        );
    }

    private function delivered(Period $period, array $f): array
    {
        return $this->parcelReport(
            $this->finance->deliveredParcels($period->from, $period->to)->when($f['rider'] ?? null, fn ($q, $r) => $q->where('rider_id', $r))
                ->when($f['method'] ?? null, fn ($q, $m) => $q->whereHas('codCollections', fn ($c) => $c->whereNotNull('active_key')->where('payment_method', $m)))
                ->with('codCollection')->latest('delivered_at'),
            ['Delivered', 'COD', 'Collected', 'Method', 'Payment status'],
            fn (StockUnit $u) => [$u->delivered_at?->local()->format('Y-m-d H:i'), Money::toCents($u->cod_amount), $u->codCollection ? Money::toCents($u->codCollection->collected_amount) : null,
                $u->codCollection?->payment_method->label() ?? '', $u->codCollection?->status->label() ?? ((float) $u->cod_amount > 0 ? 'Not collected' : 'No COD')],
            [8, 9],
        );
    }

    private function outcomes(Period $period, array $f): array
    {
        $statuses = [StockUnitStatus::Returned->value, StockUnitStatus::Rescheduled->value];

        return $this->parcelReport(
            StockUnit::whereNotNull('order_number')->whereIn('status', $statuses)
                ->where(fn ($q) => $q->where(fn ($r) => $r->where('status', 'returned')->when($period->from, fn ($q, $d) => $q->where('returned_at', '>=', $d))->when($period->to, fn ($q, $d) => $q->where('returned_at', '<', $d)))
                    ->orWhere(fn ($r) => $r->where('status', 'rescheduled')->when($period->from, fn ($q, $d) => $q->where('rescheduled_at', '>=', $d))->when($period->to, fn ($q, $d) => $q->where('rescheduled_at', '<', $d))))
                ->when($f['rider'] ?? null, fn ($q, $r) => $q->where('rider_id', $r))->latest('updated_at'),
            ['Status', 'Date', 'Remark', 'COD'],
            fn (StockUnit $u) => [$u->status->label(), ($u->returned_at ?? $u->rescheduled_at)?->local()->format('Y-m-d H:i'), $u->outcome_remark, Money::toCents($u->cod_amount)],
            [10],
        );
    }

    private function settlements(Period $period, array $f): array
    {
        return [
            'columns' => ['Reference', 'Received', 'Rider', 'Amount', 'Method', 'Payment reference', 'Received by', 'Status', 'Owed after'],
            'money' => [3, 8],
            'query' => RiderSettlement::query()
                ->when($period->from, fn ($q, $d) => $q->where('received_at', '>=', $d))->when($period->to, fn ($q, $d) => $q->where('received_at', '<', $d))
                ->when($f['rider'] ?? null, fn ($q, $r) => $q->where('rider_id', $r))
                ->when($f['method'] ?? null, fn ($q, $m) => $q->where('payment_method', $m))
                ->with(['rider:id,name', 'receiver:id,name'])->latest('received_at')->latest('id'),
            'map' => fn (RiderSettlement $s) => [$s->reference, $s->received_at->local()->format('Y-m-d H:i'), $s->rider->name, Money::toCents($s->amount), $s->payment_method->label(),
                $s->payment_reference, $s->receiver->name, $s->isVoided() ? 'Voided' : 'Received', Money::toCents($s->balance_after)],
        ];
    }

    /** Item ID, Order, Waybill, Customer, Phone, City, Rider, then the report's own columns. */
    private function parcelReport(Builder $query, array $extra, \Closure $map, array $money): array
    {
        return [
            'columns' => ['Item ID', 'Order Number', 'Waybill ID', 'Customer', 'Phone', 'City', 'Rider', ...$extra],
            'money' => $money,
            'query' => $query->with('rider:id,name'),
            'map' => fn (StockUnit $u) => [$u->unit_code, $u->order_number, $u->waybill_code, $u->customer_name, $u->customer_phone, $u->city, $u->rider?->name, ...$map($u)],
        ];
    }
}

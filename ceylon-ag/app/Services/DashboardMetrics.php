<?php

namespace App\Services;

use App\Enums\CollectionStatus;
use App\Enums\ImportBatchStatus;
use App\Enums\ParcelStatus;
use App\Enums\PaymentMethod;
use App\Enums\PrintJobStatus;
use App\Enums\SettlementStatus;
use App\Enums\StockUnitStatus;
use App\Models\CodCollection;
use App\Models\DeliveryManSettlement;
use App\Models\Parcel;
use App\Models\Payment;
use App\Models\StockImportBatch;
use App\Models\StockPrintJob;
use App\Models\StockUnit;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\Route;

/**
 * Figures for the Admin dashboard. Read-only. Amounts are summed in SQL and returned
 * as two-decimal strings through App\Support\Money.
 *
 * Everything dated uses one range, [$from, $to) as UTC instants of whole Sri Lanka days, and
 * the date of its own event: created_at for created parcels, delivered_at for deliveries,
 * collected_at / received_at for money. Order parcels (stock units with an order number and
 * a confirmed label print) and parcels created on the Parcels page are separate records, so
 * adding the two never counts a parcel twice.
 */
class DashboardMetrics
{
    public const RANGES = [7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days'];

    private CarbonImmutable $from;

    private CarbonImmutable $to;

    private CarbonImmutable $prevFrom;

    /** The last $days Sri Lanka days, today included. */
    public function for(int $days): array
    {
        $days = array_key_exists($days, self::RANGES) ? $days : 30;
        $from = LocalTime::startOfDay(LocalTime::now()->subDays($days - 1)->toDateString());

        return ['days' => $days] + $this->forRange($from, LocalTime::dayRange()[1]);
    }

    /**
     * Figures for the Sri Lanka days from $from (inclusive) to $to (exclusive), e.g. a Period.
     * KPIs compare with the same number of days just before.
     */
    public function forRange(CarbonInterface $from, CarbonInterface $to): array
    {
        $this->from = CarbonImmutable::instance($from);
        // Inclusive end for whereBetween: the last second of the last day.
        $this->to = CarbonImmutable::instance($to)->subSecond();
        $days = max(1, (int) round($this->from->diffInDays(CarbonImmutable::instance($to))));
        $this->prevFrom = $this->from->subDays($days);

        return [
            'from' => $this->from,
            'to' => CarbonImmutable::instance($to),
            'kpis' => $this->kpis(),
            'trend' => $this->trend(),
            'statusMix' => $this->statusMix(),
            'attention' => $this->attention(),
            'topDeliveryMen' => $this->topDeliveryMen(),
        ];
    }

    private function kpis(): array
    {
        $created = fn ($from, $to) => Parcel::whereBetween('created_at', [$from, $to])->count();
        $delivered = fn ($from, $to) => Parcel::where('status', ParcelStatus::Delivered->value)->whereBetween('delivered_at', [$from, $to]);
        // The same money as the chart: Parcels-page payments plus COD collections Finance counts.
        $collected = fn ($from, $to) => $this->money(Money::fromCents(
            Money::toCents($this->money(Payment::whereBetween('received_at', [$from, $to])->sum('amount')))
            + Money::toCents($this->money(CodCollection::query()->counting()->whereBetween('collected_at', [$from, $to])->sum('collected_amount')))
        ));
        $prevTo = $this->from->subSecond();

        $deliveredNow = $delivered($this->from, $this->to)->count();
        $returnedNow = Parcel::whereIn('status', [ParcelStatus::ReturnPending->value, ParcelStatus::ReturnedToWarehouse->value])
            ->whereBetween('updated_at', [$this->from, $this->to])->count();

        $cashOut = Payment::query()->whereNotNull('collected_by')
            ->whereIn('method', [PaymentMethod::Cod->value, PaymentMethod::Cash->value])
            ->whereNull('settlement_id');

        return [
            'parcels' => ['value' => $created($this->from, $this->to), 'previous' => $created($this->prevFrom, $prevTo)],
            'delivered' => ['value' => $deliveredNow, 'previous' => $delivered($this->prevFrom, $prevTo)->count()],
            // Of the parcels that finished in the period, the share delivered (not returned).
            'success_rate' => $deliveredNow + $returnedNow > 0 ? round(100 * $deliveredNow / ($deliveredNow + $returnedNow), 1) : null,
            'sales' => ['value' => $this->money($delivered($this->from, $this->to)->sum('total_amount')), 'previous' => $this->money($delivered($this->prevFrom, $prevTo)->sum('total_amount'))],
            'collected' => ['value' => $collected($this->from, $this->to), 'previous' => $collected($this->prevFrom, $prevTo)],
            'cash_with_riders' => ['value' => $this->money($cashOut->sum('amount')), 'riders' => (clone $cashOut)->distinct()->count('collected_by')],
        ];
    }

    /**
     * One point per day: parcels created, delivered, and money collected. Order parcels and
     * Parcels-page parcels are added together; money is rider/customer COD collections that
     * Finance counts as collected, plus payments recorded on Parcels-page parcels.
     */
    private function trend(): array
    {
        $day = fn (string $column) => LocalTime::dateSql($column);
        $perDay = fn ($query, string $column, string $value = 'count(*)') => $query->whereBetween($column, [$this->from, $this->to])
            ->selectRaw($day($column)." as d, {$value} as n")->groupBy('d')->pluck('n', 'd');
        // Per-day maps added together; $cents for money (summed in whole cents, never as floats).
        $add = fn (array $maps, bool $cents = false) => collect($maps)->reduce(function ($sum, $map) use ($cents) {
            foreach ($map as $d => $n) {
                $sum[$d] = ($sum[$d] ?? 0) + ($cents ? Money::toCents(is_float($n) ? number_format($n, 2, '.', '') : $n) : (int) $n);
            }

            return $sum;
        }, []);

        $created = $add([
            $perDay(Parcel::query(), 'created_at'),
            $perDay($this->orders(), 'created_at'),
        ]);
        $delivered = $add([
            $perDay(Parcel::where('status', ParcelStatus::Delivered->value), 'delivered_at'),
            $perDay($this->orders()->where('status', StockUnitStatus::Delivered->value), 'delivered_at'),
        ]);
        $collected = $add([
            $perDay(Payment::query(), 'received_at', 'sum(amount)'),
            $perDay(CodCollection::query()->counting(), 'collected_at', 'sum(collected_amount)'),
        ], cents: true);

        $out = ['labels' => [], 'dates' => [], 'created' => [], 'delivered' => [], 'collected' => []];
        foreach (CarbonPeriod::create($this->from->local()->startOfDay(), '1 day', $this->to->local()->startOfDay()) as $date) {
            $key = $date->toDateString();
            $out['dates'][] = $key;
            $out['labels'][] = $date->format('d M');
            $out['created'][] = $created[$key] ?? 0;
            $out['delivered'][] = $delivered[$key] ?? 0;
            $out['collected'][] = Money::fromCents($collected[$key] ?? 0);
        }

        return $out;
    }

    /** Parcels open right now (not delivered or cancelled), by status. */
    private function statusMix(): array
    {
        $counts = Parcel::whereNotIn('status', [ParcelStatus::Delivered->value, ParcelStatus::Cancelled->value])
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return collect(ParcelStatus::cases())
            ->filter(fn ($s) => ($counts[$s->value] ?? 0) > 0)
            ->map(fn ($s) => ['status' => $s->value, 'label' => $s->label(), 'color' => $s->color(), 'count' => (int) $counts[$s->value]])
            ->values()->all();
    }

    /** Things waiting on an Admin, each linking to where it is handled. Zero-count items are left out. */
    private function attention(): array
    {
        $items = [
            ['New users waiting for a role', User::awaitingRole()->count(), 'bi-person-plus', 'warning', route('admin.users.index').'#pending-registrations'],
            ['Registration requests', User::deliveryMen()->where('status', User::STATUS_PENDING)->count(), 'bi-person-plus', 'warning', route('admin.dashboard').'#registrations'],
            ['Parcels waiting to be assigned', Parcel::whereIn('status', [ParcelStatus::AtWarehouse->value, ParcelStatus::ReturnedToWarehouse->value])->whereNull('assigned_to')->count(), 'bi-truck', 'primary', route('admin.parcels.index', ['status' => ParcelStatus::AtWarehouse->value])],
            ['Settlements to verify', DeliveryManSettlement::where('status', SettlementStatus::Submitted->value)->count(), 'bi-cash-coin', 'success', null],
            ['Uploads waiting for label printing', StockImportBatch::whereIn('status', [ImportBatchStatus::PendingPrint->value, ImportBatchStatus::Printing->value])->count(), 'bi-printer', 'secondary', route('admin.stock-imports.index')],
            ['Failed label prints', StockPrintJob::where('status', PrintJobStatus::Failed->value)->whereHas('batch', fn ($q) => $q->where('status', '!=', ImportBatchStatus::Printed->value))->count(), 'bi-exclamation-triangle', 'danger', route('admin.stock-imports.index')],
        ];

        // Dated: delivered in the selected days with COD that is not collected (or not verified) yet.
        $uncollected = $this->orders()->where('status', StockUnitStatus::Delivered->value)
            ->whereBetween('delivered_at', [$this->from, $this->to])->where('cod_amount', '>', 0)
            ->whereDoesntHave('codCollections', fn ($q) => $q->whereNotNull('active_key')->whereIn('status', CollectionStatus::countingValues()))
            ->count();
        array_splice($items, 2, 0, [['Delivered in this period, COD not collected', $uncollected, 'bi-hourglass-split', 'warning', Route::has('admin.finance.collections.index') ? route('admin.finance.collections.index') : null]]);

        return collect($items)->filter(fn ($i) => $i[1] > 0)
            ->map(fn ($i) => ['label' => $i[0], 'count' => $i[1], 'icon' => $i[2], 'color' => $i[3], 'href' => $i[4]])
            ->values()->all();
    }

    private function topDeliveryMen(): array
    {
        $parcels = Parcel::where('status', ParcelStatus::Delivered->value)
            ->whereBetween('delivered_at', [$this->from, $this->to])
            ->whereNotNull('assigned_to')
            ->selectRaw('assigned_to as uid, count(*) as n')->groupBy('assigned_to')->pluck('n', 'uid');
        $orders = $this->orders()->where('status', StockUnitStatus::Delivered->value)
            ->whereBetween('delivered_at', [$this->from, $this->to])
            ->whereNotNull('rider_id')
            ->selectRaw('rider_id as uid, count(*) as n')->groupBy('rider_id')->pluck('n', 'uid');

        $counts = collect();
        foreach ([$parcels, $orders] as $map) {
            foreach ($map as $uid => $n) {
                $counts[$uid] = ($counts[$uid] ?? 0) + (int) $n;
            }
        }
        $counts = $counts->sortDesc()->take(5);

        $names = User::whereIn('id', $counts->keys())->pluck('name', 'id');

        return $counts->map(fn ($n, $id) => ['name' => $names[$id] ?? 'Unknown', 'delivered' => (int) $n])->values()->all();
    }

    /** Order parcels: stock units with an order number whose label print was confirmed (as DeliveryTotals). */
    private function orders()
    {
        return StockUnit::query()->whereNotNull('order_number')->whereNotNull('printed_at');
    }

    private function money(mixed $value): string
    {
        return Money::fromCents(Money::toCents($value));
    }
}

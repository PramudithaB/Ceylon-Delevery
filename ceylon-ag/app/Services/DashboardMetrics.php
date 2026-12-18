<?php

namespace App\Services;

use App\Enums\ImportBatchStatus;
use App\Enums\ParcelStatus;
use App\Enums\PaymentMethod;
use App\Enums\PrintJobStatus;
use App\Enums\SettlementStatus;
use App\Models\DeliveryManSettlement;
use App\Models\Parcel;
use App\Models\Payment;
use App\Models\StockImportBatch;
use App\Models\StockPrintJob;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;

/**
 * Figures for the Admin dashboard. Read-only. Amounts are summed in SQL and returned
 * as two-decimal strings through App\Support\Money.
 */
class DashboardMetrics
{
    public const RANGES = [7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days'];

    private CarbonImmutable $from;

    private CarbonImmutable $to;

    private CarbonImmutable $prevFrom;

    public function for(int $days): array
    {
        $days = array_key_exists($days, self::RANGES) ? $days : 30;
        // Sri Lanka days, as UTC instants for the queries.
        $this->to = LocalTime::dayRange()[1]->subSecond();
        $this->from = LocalTime::startOfDay(LocalTime::now()->subDays($days - 1)->toDateString());
        $this->prevFrom = $this->from->subDays($days);

        return [
            'days' => $days,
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
        $collected = fn ($from, $to) => Payment::whereBetween('received_at', [$from, $to]);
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
            'collected' => ['value' => $this->money($collected($this->from, $this->to)->sum('amount')), 'previous' => $this->money($collected($this->prevFrom, $prevTo)->sum('amount'))],
            'cash_with_riders' => ['value' => $this->money($cashOut->sum('amount')), 'riders' => (clone $cashOut)->distinct()->count('collected_by')],
        ];
    }

    /** One point per day: parcels created, delivered, and money collected. */
    private function trend(): array
    {
        $day = fn (string $column) => LocalTime::dateSql($column);

        $created = Parcel::whereBetween('created_at', [$this->from, $this->to])
            ->selectRaw($day('created_at').' as d, count(*) as n')->groupBy('d')->pluck('n', 'd');
        $delivered = Parcel::where('status', ParcelStatus::Delivered->value)->whereBetween('delivered_at', [$this->from, $this->to])
            ->selectRaw($day('delivered_at').' as d, count(*) as n')->groupBy('d')->pluck('n', 'd');
        $collected = Payment::whereBetween('received_at', [$this->from, $this->to])
            ->selectRaw($day('received_at').' as d, sum(amount) as n')->groupBy('d')->pluck('n', 'd');

        $out = ['labels' => [], 'dates' => [], 'created' => [], 'delivered' => [], 'collected' => []];
        foreach (CarbonPeriod::create($this->from->local()->startOfDay(), '1 day', $this->to->local()->startOfDay()) as $date) {
            $key = $date->toDateString();
            $out['dates'][] = $key;
            $out['labels'][] = $date->format('d M');
            $out['created'][] = (int) ($created[$key] ?? 0);
            $out['delivered'][] = (int) ($delivered[$key] ?? 0);
            $out['collected'][] = $this->money($collected[$key] ?? 0);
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
            ['Registration requests', User::where('role', User::ROLE_DELIVERY_MAN)->where('status', User::STATUS_PENDING)->count(), 'bi-person-plus', 'warning', route('admin.dashboard').'#registrations'],
            ['Parcels waiting to be assigned', Parcel::whereIn('status', [ParcelStatus::AtWarehouse->value, ParcelStatus::ReturnedToWarehouse->value])->whereNull('assigned_to')->count(), 'bi-truck', 'primary', route('admin.parcels.index', ['status' => ParcelStatus::AtWarehouse->value])],
            ['Settlements to verify', DeliveryManSettlement::where('status', SettlementStatus::Submitted->value)->count(), 'bi-cash-coin', 'success', null],
            ['Uploads waiting for label printing', StockImportBatch::whereIn('status', [ImportBatchStatus::PendingPrint->value, ImportBatchStatus::Printing->value])->count(), 'bi-printer', 'secondary', route('admin.stock-imports.index')],
            ['Failed label prints', StockPrintJob::where('status', PrintJobStatus::Failed->value)->whereHas('batch', fn ($q) => $q->where('status', '!=', ImportBatchStatus::Printed->value))->count(), 'bi-exclamation-triangle', 'danger', route('admin.stock-imports.index')],
        ];

        return collect($items)->filter(fn ($i) => $i[1] > 0)
            ->map(fn ($i) => ['label' => $i[0], 'count' => $i[1], 'icon' => $i[2], 'color' => $i[3], 'href' => $i[4]])
            ->values()->all();
    }

    private function topDeliveryMen(): array
    {
        $counts = Parcel::where('status', ParcelStatus::Delivered->value)
            ->whereBetween('delivered_at', [$this->from, $this->to])
            ->whereNotNull('assigned_to')
            ->selectRaw('assigned_to as uid, count(*) as n')->groupBy('assigned_to')
            ->orderByDesc('n')->limit(5)->pluck('n', 'uid');

        $names = User::whereIn('id', $counts->keys())->pluck('name', 'id');

        return $counts->map(fn ($n, $id) => ['name' => $names[$id] ?? 'Unknown', 'delivered' => (int) $n])->values()->all();
    }

    private function money(mixed $value): string
    {
        return Money::fromCents(Money::toCents($value));
    }
}

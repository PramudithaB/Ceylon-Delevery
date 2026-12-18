<?php

namespace App\Services\Tracking;

use App\Enums\StockUnitStatus;
use App\Models\StockMovement;
use App\Models\StockUnit;
use Carbon\CarbonInterface;

/**
 * Public parcel tracking for customers, from the existing order records and their status
 * history (stock_movements). Nothing is stored or created here.
 *
 * Only customer-safe facts leave this class: Order ID, Waybill ID, the public status and
 * the dates of each step. Never the customer's name, address or phone, COD or payment
 * details, remarks, Admin or Delivery Man names, internal IDs or barcodes.
 *
 * Deleted, cancelled and non-order records are reported as "not found", exactly like an ID
 * that does not exist, so a lookup reveals nothing about records it doesn't show.
 */
class PublicTracking
{
    /** Allowed characters of a tracking ID (Order IDs are typed by Admins, Waybill IDs are WAY-YYYYMMDD-NNNNNN). */
    public const PATTERN = '/^[A-Za-z0-9][A-Za-z0-9\-_\/.#]{0,49}$/';

    /** Public stages, in order. Returned and Rescheduled are outcomes shown at the last stage. */
    public const STAGES = [
        'pending_print' => ['Order Registered', 'bi-receipt'],
        'in_warehouse' => ['In Warehouse', 'bi-building-check'],
        'shipping' => ['Shipping', 'bi-truck'],
        'delivered' => ['Delivered', 'bi-house-check'],
    ];

    /** key => [label, tone, icon, what it means for the customer] */
    public const STATUSES = [
        'pending_print' => ['Pending Print', 'secondary', 'bi-receipt', 'Your order is registered. Its delivery label is being prepared.'],
        'in_warehouse' => ['In Warehouse', 'info', 'bi-building-check', 'Your parcel is at our warehouse and being prepared for shipping.'],
        'shipping' => ['Shipping', 'primary', 'bi-truck', 'Your parcel is on its way to you.'],
        'rescheduled' => ['Rescheduled', 'warning', 'bi-calendar-event', 'Your delivery has been rescheduled. It has not been delivered yet.'],
        'returned' => ['Returned', 'danger', 'bi-arrow-return-left', 'This parcel was returned and has not been delivered.'],
        'delivered' => ['Delivered', 'success', 'bi-check2-circle', 'Your parcel has been delivered.'],
    ];

    public static function normalise(?string $id): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $id) ?? ''), 0, 60);
    }

    public static function isWellFormed(string $id): bool
    {
        return (bool) preg_match(self::PATTERN, $id);
    }

    /**
     * @return array{order_id: string, waybill_id: string, status: array, stages: list<array>, events: list<array>, updated_at: ?CarbonInterface}|null
     */
    public function find(string $id): ?array
    {
        $id = self::normalise($id);
        if (! self::isWellFormed($id)) {
            return null;
        }

        $upper = strtoupper($id);
        $unit = StockUnit::query() // soft-deleted records are excluded by the model
            ->whereNotNull('order_number')
            ->where('status', '!=', StockUnitStatus::Cancelled->value)
            ->where(fn ($q) => $q->where('waybill_code', $upper)->orWhereIn('order_number', array_unique([$id, $upper])))
            ->first(['id', 'order_number', 'waybill_code', 'status', 'created_at', 'received_date', 'printed_at', 'shipped_at', 'returned_at', 'rescheduled_at', 'delivered_at', 'updated_at']);

        return $unit ? $this->present($unit) : null;
    }

    public static function publicKey(StockUnitStatus $status): string
    {
        return match ($status) {
            StockUnitStatus::SavedPendingPrint, StockUnitStatus::Printing, StockUnitStatus::PrintFailed, StockUnitStatus::PrintedConfirmed => 'pending_print',
            StockUnitStatus::InWarehouse, StockUnitStatus::Allocated, StockUnitStatus::ReturnedToWarehouse => 'in_warehouse',
            StockUnitStatus::Shipping, StockUnitStatus::Dispatched => 'shipping',
            StockUnitStatus::Rescheduled => 'rescheduled',
            StockUnitStatus::Returned => 'returned',
            StockUnitStatus::Delivered => 'delivered',
            StockUnitStatus::Cancelled => 'pending_print', // never shown: cancelled records are not found
        };
    }

    private function present(StockUnit $unit): array
    {
        $key = self::publicKey($unit->status);
        $events = $this->events($unit);

        // When each stage was last reached (from the history; the stamped columns as a fallback).
        $reached = [
            'pending_print' => $unit->created_at,
            'in_warehouse' => $this->last($events, 'in_warehouse') ?? $unit->printed_at,
            'shipping' => $this->last($events, 'shipping') ?? $unit->shipped_at,
            'delivered' => $unit->delivered_at,
        ];

        $currentIndex = match ($key) {
            'pending_print' => 0,
            'in_warehouse' => 1,
            'shipping' => 2,
            'rescheduled', 'returned', 'delivered' => 3,
        };

        $stages = [];
        foreach (array_keys(self::STAGES) as $i => $stage) {
            [$label, $icon] = self::STAGES[$stage];
            $state = $i < $currentIndex ? 'done' : ($i === $currentIndex ? 'current' : 'upcoming');
            $at = $i <= $currentIndex ? $reached[$stage] : null;

            // The last stage shows the actual outcome: never "Delivered" for a returned or rescheduled parcel.
            if ($i === 3 && in_array($key, ['rescheduled', 'returned'], true)) {
                [$label, $tone, $icon] = self::STATUSES[$key];
                $state = $key === 'returned' ? 'alert' : 'warning';
                $at = $key === 'returned' ? $unit->returned_at : $unit->rescheduled_at;
            } elseif ($i === 3 && $key === 'delivered') {
                $state = 'done';
            }

            $stages[] = ['key' => $stage, 'label' => $label, 'icon' => $icon, 'state' => $state, 'at' => $at];
        }

        [$label, $tone, $icon, $description] = self::STATUSES[$key];

        return [
            'order_id' => (string) $unit->order_number,
            'waybill_id' => (string) $unit->waybill_code,
            'status' => ['key' => $key, 'label' => $label, 'tone' => $tone, 'icon' => $icon, 'description' => $description],
            'stages' => $stages,
            'events' => array_reverse($events), // newest first
            'updated_at' => collect($events)->last()['at'] ?? $unit->created_at,
        ];
    }

    /**
     * The customer-facing history: one entry per public status change, oldest first.
     * Internal steps (printing, allocation…) are folded into the public stage they belong to.
     *
     * @return list<array{key: string, label: string, tone: string, icon: string, description: string, at: CarbonInterface}>
     */
    private function events(StockUnit $unit): array
    {
        $events = [$this->event('pending_print', $unit->created_at, 'Order registered')];

        $moves = StockMovement::where('stock_unit_id', $unit->id)->orderBy('created_at')->orderBy('id')->get(['to_status', 'created_at']);
        foreach ($moves as $move) {
            if (! $move->to_status || $move->to_status === StockUnitStatus::Cancelled) {
                continue;
            }
            $key = self::publicKey($move->to_status);
            if ($key === end($events)['key']) {
                continue; // e.g. Printing → Printed: still "Pending Print" for the customer
            }
            $events[] = $this->event($key, $move->created_at);
        }

        return $events;
    }

    private function event(string $key, ?CarbonInterface $at, ?string $label = null): array
    {
        [$status, $tone, $icon, $description] = self::STATUSES[$key];

        return ['key' => $key, 'label' => $label ?? $status, 'tone' => $tone, 'icon' => $icon, 'description' => $description, 'at' => $at];
    }

    private function last(array $events, string $key): ?CarbonInterface
    {
        $at = null;
        foreach ($events as $event) {
            if ($event['key'] === $key) {
                $at = $event['at'];
            }
        }

        return $at;
    }
}

<?php

namespace App\Http\Controllers\Admin\Stock;

use App\Enums\StockUnitStatus;
use App\Http\Controllers\Controller;
use App\Models\RiderAssignment;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\Riders\RiderAssignmentService;
use App\Services\Riders\RiderStats;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Assign Parcels: who has which parcel, today and in the past. Every figure is counted from
 * the parcels and their assignment history; a parcel is counted once, by its current status.
 */
class AssignmentController extends Controller
{
    public const STATUSES = ['shipping', 'delivered', 'returned', 'rescheduled'];

    public function index(Request $request, RiderStats $stats): View
    {
        $this->authorize('viewAny', StockUnit::class);
        $f = array_filter($request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'rider' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'scope' => ['nullable', Rule::in(['current', 'history'])],
        ]), fn ($v) => $v !== null && $v !== '');

        $units = $this->parcels($f)->with(['rider:id,name', 'assigner:id,name'])
            ->withCount('riderAssignments')->paginate(50)->withQueryString();

        $assigned = fn () => StockUnit::whereNotNull('order_number')->whereNotNull('rider_id');
        $riders = User::deliveryMen()->where('status', User::STATUS_APPROVED)->orderBy('name')->get(['id', 'name', 'is_active', 'phone']);
        // Cards and the rider table cover the chosen dates; with none, today (Sri Lanka time).
        $from = isset($f['from']) ? LocalTime::startOfDay($f['from']) : LocalTime::today();
        $to = isset($f['to']) ? LocalTime::dayRange($f['to'])[1] : LocalTime::dayRange($from)[1];
        if ($to <= $from) {
            $to = LocalTime::dayRange($from)[1];
        }
        $today = $stats->range($from, $to);
        $inRange = fn (string $status, string $column) => StockUnit::whereNotNull('order_number')->whereNotNull('rider_id')
            ->where('status', $status)->where($column, '>=', $from)->where($column, '<', $to)->count();
        $lastDay = $to->subDay()->local();

        return view('admin.stock.assignments.index', [
            'rangeLabel' => isset($f['from']) || isset($f['to'])
                ? $from->local()->format('d M Y').($lastDay->toDateString() !== $from->local()->toDateString() ? ' – '.$lastDay->format('d M Y') : '')
                : 'Today',
            'units' => $units,
            'filters' => $f,
            'riders' => $riders,
            'activeRiders' => RiderAssignmentService::assignableRiders()->orderBy('name')->get(['id', 'name']),
            'today' => $today,
            'totals' => [
                'assigned_today' => RiderAssignment::where('assigned_at', '>=', $from)->where('assigned_at', '<', $to)->distinct()->count('stock_unit_id'),
                'out' => $assigned()->where('status', StockUnitStatus::Shipping->value)->count(),
                'delivered' => $inRange(StockUnitStatus::Delivered->value, 'delivered_at'),
                'returned' => $inRange(StockUnitStatus::Returned->value, 'returned_at'),
                'rescheduled' => $inRange(StockUnitStatus::Rescheduled->value, 'rescheduled_at'),
            ],
        ]);
    }

    /** One parcel: every assignment, every status change, and its COD collections. */
    public function history(StockUnit $unit): View
    {
        $this->authorize('viewAny', StockUnit::class);
        abort_unless($unit->isOrder(), 404);

        return view('admin.stock.assignments.history', [
            'unit' => $unit->load(['rider:id,name', 'riderAssignments.rider:id,name', 'riderAssignments.assigner:id,name', 'riderAssignments.ender:id,name', 'codCollections.rider:id,name', 'codCollections.recorder:id,name']),
            'movements' => StockMovement::where('stock_unit_id', $unit->id)->with('user:id,name,role')->orderBy('created_at')->orderBy('id')->get(),
        ]);
    }

    public function reassign(Request $request, RiderAssignmentService $assignments): RedirectResponse
    {
        $this->authorize('update', StockUnit::class);
        $data = $request->validate([
            'units' => ['required', 'array', 'min:1', 'max:500'],
            'units.*' => ['integer'],
            'rider_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['units.required' => 'Select the parcels to reassign.', 'rider_id.required' => 'Choose the rider to give them to.']);

        $rider = RiderAssignmentService::resolveRider($data['rider_id']);
        $count = $assignments->reassign($data['units'], $rider, $request->user(), $data['note'] ?? null);

        return back()->with('status', "{$count} ".str('parcel')->plural($count)." reassigned to {$rider->name}. The previous assignments stay in each parcel's history.");
    }

    private function parcels(array $f): Builder
    {
        return StockUnit::query()->whereNotNull('order_number')
            ->when(($f['scope'] ?? 'current') === 'history' && isset($f['rider']),
                // Every parcel the rider ever had, also those reassigned to someone else since.
                fn ($q) => $q->whereIn('id', RiderAssignment::where('rider_id', $f['rider'])->select('stock_unit_id')),
                fn ($q) => $q->whereNotNull('rider_id')->when($f['rider'] ?? null, fn ($q, $r) => $q->where('rider_id', $r)))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($f['from'] ?? null, fn ($q, $d) => $q->where('assigned_at', '>=', LocalTime::startOfDay($d)))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->where('assigned_at', '<', LocalTime::dayRange($d)[1]))
            ->when($f['q'] ?? null, function ($q, $term) {
                $code = strtoupper(trim($term));
                $q->where(fn ($w) => $w->where('order_number', trim($term))->orWhere('waybill_code', $code)->orWhere('unit_code', $code)->orWhere('barcode', $code));
            })
            ->orderByDesc('assigned_at')->orderByDesc('id');
    }
}

<?php

namespace App\Http\Controllers\Delivery;

use App\Enums\CollectionMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Delivery\RecordOutcomeRequest;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Services\Riders\RiderOutcomeService;
use App\Support\Filters\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * My Assigned Parcels. Every query starts from rider_id = the logged-in rider, and every
 * single parcel goes through the handleAsRider policy, so a rider never sees anyone else's.
 */
class RiderParcelController extends Controller
{
    public const FILTERS = ['shipping' => 'To deliver', 'delivered' => 'Delivered', 'returned' => 'Returned', 'rescheduled' => 'Rescheduled', 'all' => 'All'];

    public function index(Request $request): View
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(self::FILTERS))],
            'date' => ['nullable', 'date'], // older links: one day
        ]);
        $status = $f['status'] ?? 'shipping';
        if (! empty($f['date'])) {
            $request->merge(['period' => 'custom', 'from' => $f['date'], 'to' => $f['date']]);
        }
        $period = Period::fromRequest($request, 'all');
        // Each list by its own date: delivered, returned or rescheduled time; otherwise when it was assigned.
        $column = ['delivered' => 'delivered_at', 'returned' => 'returned_at', 'rescheduled' => 'rescheduled_at'][$status] ?? 'assigned_at';

        $parcels = StockUnit::where('rider_id', $request->user()->id)->whereNotNull('order_number')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($period->from, fn ($q, $d) => $q->where($column, '>=', $d))
            ->when($period->to, fn ($q, $d) => $q->where($column, '<', $d))
            ->when(trim((string) ($f['q'] ?? '')), function ($q, $term) {
                $code = strtoupper($term);
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($w) => $w->where('order_number', $term)->orWhere('waybill_code', $code)->orWhere('unit_code', $code)->orWhere('barcode', $code)
                    ->orWhere('customer_name', 'like', $like)->orWhere('city', 'like', $like)->orWhere('customer_phone', 'like', $like));
            })
            ->orderByRaw($status === 'shipping' ? 'assigned_at asc' : 'updated_at desc')->orderBy('id')
            ->paginate(30)->withQueryString();

        $counts = StockUnit::where('rider_id', $request->user()->id)->whereNotNull('order_number')
            ->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('delivery.parcels.index', ['parcels' => $parcels, 'status' => $status, 'filters' => $f, 'counts' => $counts, 'period' => $period]);
    }

    public function show(StockUnit $unit): View
    {
        $this->authorize('handleAsRider', $unit);

        return view('delivery.parcels.show', [
            'unit' => $unit->load('codCollection'),
            'methods' => CollectionMethod::cases(),
            'movements' => StockMovement::where('stock_unit_id', $unit->id)->orderBy('created_at')->orderBy('id')->get(['from_status', 'to_status', 'created_at', 'notes']),
            'key' => (string) Str::uuid(),
        ]);
    }

    public function deliver(RecordOutcomeRequest $request, StockUnit $unit, RiderOutcomeService $outcomes): RedirectResponse
    {
        return $this->record($request, $unit, 'delivered', $outcomes);
    }

    public function markReturned(RecordOutcomeRequest $request, StockUnit $unit, RiderOutcomeService $outcomes): RedirectResponse
    {
        return $this->record($request, $unit, 'returned', $outcomes);
    }

    public function reschedule(RecordOutcomeRequest $request, StockUnit $unit, RiderOutcomeService $outcomes): RedirectResponse
    {
        return $this->record($request, $unit, 'rescheduled', $outcomes);
    }

    private function record(RecordOutcomeRequest $request, StockUnit $unit, string $outcome, RiderOutcomeService $outcomes): RedirectResponse
    {
        $this->authorize('handleAsRider', $unit);
        $result = $outcomes->record($unit, $outcome, $request->user(), $request->outcomeData());

        return redirect()->route('delivery.parcels.show', $unit)->with($result['changed'] ? 'status' : 'error', $result['message']);
    }
}

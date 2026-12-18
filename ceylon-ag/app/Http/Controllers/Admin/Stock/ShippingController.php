<?php

namespace App\Http\Controllers\Admin\Stock;

use App\Enums\StockUnitStatus;
use App\Http\Controllers\Admin\Stock\Concerns\ListsOrderRecords;
use App\Http\Controllers\Admin\Stock\Concerns\PresentsScans;
use App\Http\Controllers\Controller;
use App\Models\StockUnit;
use App\Services\Orders\ShippingService;
use App\Support\LocalTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Shipping: parcels out for delivery (status SHIPPING), waiting for their outcome.
 * Scan in Returned or Rescheduled mode, or select delivered parcels and confirm them.
 */
class ShippingController extends Controller
{
    use ListsOrderRecords, PresentsScans;

    public function index(Request $request): View
    {
        $this->authorize('viewAny', StockUnit::class);
        $filters = $this->listFilters($request);

        return view('admin.stock.shipping.index', [
            'units' => $this->listQuery(StockUnitStatus::Shipping, $filters, 'shipped_at')
                ->with(['batch:id,batch_code', 'shipper:id,name', 'rider:id,name'])->paginate(50)->withQueryString(),
            'filters' => $filters,
            'cities' => $this->citiesIn(StockUnitStatus::Shipping),
            'riders' => $this->riderOptions(),
            'today' => $this->orders(StockUnitStatus::Shipping)->where('shipped_at', '>=', LocalTime::today())->count(),
            'counts' => [
                'returned' => $this->orders(StockUnitStatus::Returned)->count(),
                'rescheduled' => $this->orders(StockUnitStatus::Rescheduled)->count(),
                'delivered' => $this->orders(StockUnitStatus::Delivered)->count(),
            ],
        ]);
    }

    /** Scan a label in Returned or Rescheduled mode: SHIPPING → RETURNED / RESCHEDULED. */
    public function scan(Request $request, ShippingService $shipping): JsonResponse|RedirectResponse
    {
        $this->authorize('update', StockUnit::class);
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:64'],
            'mode' => ['required', Rule::in([StockUnitStatus::Returned->value, StockUnitStatus::Rescheduled->value])],
        ], ['mode.required' => 'Choose Returned or Rescheduled before scanning.', 'mode.in' => 'Choose Returned or Rescheduled before scanning.']);

        return $this->scanResponse($request, $shipping->scan((string) ($data['code'] ?? ''), StockUnitStatus::from($data['mode']), $request->user()));
    }

    /** Mark the selected parcels as Delivered (after the Delivery Man confirmed them). */
    public function deliver(Request $request, ShippingService $shipping): RedirectResponse
    {
        $this->authorize('update', StockUnit::class);
        $data = $request->validate([
            'units' => ['required', 'array', 'min:1', 'max:500'],
            'units.*' => ['integer'],
            'expected' => ['required', 'integer'],
        ], ['units.required' => 'Select the delivered parcels first.']);

        if ((int) $data['expected'] !== count(array_unique($data['units']))) {
            return back()->with('error', 'The selection changed before confirming. Nothing was marked Delivered: select again.');
        }

        $count = $shipping->markDelivered($data['units'], $request->user());

        return redirect()->route('admin.shipping.index', $request->only(['q', 'city', 'from', 'to', 'page']))
            ->with('status', number_format($count).' '.str('parcel')->plural($count).' marked Delivered. '.($count === 1 ? 'It is' : 'They are').' now on Successfully Delivered.');
    }

    private function orders(StockUnitStatus $status)
    {
        return StockUnit::where('status', $status->value)->whereNotNull('order_number');
    }
}

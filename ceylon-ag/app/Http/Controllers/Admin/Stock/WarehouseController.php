<?php

namespace App\Http\Controllers\Admin\Stock;

use App\Enums\StockScanResult;
use App\Enums\StockScanType;
use App\Enums\StockUnitStatus;
use App\Http\Controllers\Admin\Stock\Concerns\ListsOrderRecords;
use App\Http\Controllers\Admin\Stock\Concerns\PresentsScans;
use App\Http\Controllers\Controller;
use App\Models\StockScan;
use App\Models\StockUnit;
use App\Services\Orders\ShippingService;
use App\Services\Riders\RiderAssignmentService;
use App\Services\Stock\StockCodeGenerator;
use App\Services\Stock\StockScanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * In Warehouse: order records whose label printing an Admin confirmed (status IN_WAREHOUSE).
 * Scanning a label here moves the record to Shipping.
 */
class WarehouseController extends Controller
{
    use ListsOrderRecords, PresentsScans;

    public function index(Request $request): View
    {
        $this->authorize('viewAny', StockUnit::class);
        $filters = $this->listFilters($request);

        return view('admin.stock.warehouse.index', [
            'units' => $this->listQuery(StockUnitStatus::InWarehouse, $filters, 'printed_at')
                ->with(['batch:id,batch_code', 'printConfirmer:id,name'])->paginate(50)->withQueryString(),
            'filters' => $filters,
            'notice' => $this->notice($filters['q'] ?? null),
            'cities' => $this->citiesIn(StockUnitStatus::InWarehouse),
            'shippingCount' => StockUnit::where('status', StockUnitStatus::Shipping->value)->whereNotNull('order_number')->count(),
            'riders' => RiderAssignmentService::assignableRiders()->orderBy('name')->get(['id', 'name', 'phone'])
                ->each(fn ($r) => $r->setAttribute('out', StockUnit::where('rider_id', $r->id)->where('status', StockUnitStatus::Shipping->value)->count())),
        ]);
    }

    /**
     * Scan a label: IN_WAREHOUSE → SHIPPING, assigned to the chosen rider.
     * JSON for the scanner box; a redirect without JavaScript.
     */
    public function ship(Request $request, ShippingService $shipping): JsonResponse|RedirectResponse
    {
        $this->authorize('update', StockUnit::class);
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:64'],
            'rider_id' => ['required', 'integer'],
        ], ['rider_id.required' => 'Choose a rider before scanning.']);

        // Checked here, not only in the list: only an active, approved Delivery Man (never an Admin).
        $rider = RiderAssignmentService::resolveRider($data['rider_id']);

        return $this->scanResponse($request, $shipping->ship((string) ($data['code'] ?? ''), $request->user(), $rider));
    }

    public function scan(): View
    {
        $this->authorize('create', StockScan::class);

        return view('admin.stock.warehouse.scan');
    }

    public function scanStore(Request $request, StockScanService $scanner): JsonResponse
    {
        $this->authorize('create', StockScan::class);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64'],
            'type' => ['required', 'in:'.StockScanType::Verify->value],
        ]);

        $scan = $scanner->scan($data['code'], StockScanType::from($data['type']), $request->user());
        $unit = $scan['unit'];

        return response()->json([
            'result' => $scan['result']->value,
            'ok' => $scan['result'] === StockScanResult::Ok,
            'label' => $scan['result']->label(),
            'message' => $scan['message'],
            'unit' => $unit ? [
                'code' => $unit->unit_code,
                'barcode' => $unit->barcode,
                'product' => $unit->title(),
                'status' => $unit->status->label(),
                'url' => route('admin.stock-units.show', $unit),
            ] : null,
        ]);
    }

    /**
     * When a searched code belongs to a record that is not In Warehouse, say where it is
     * without listing it.
     */
    private function notice(?string $q): ?string
    {
        if ($q === null) {
            return null;
        }

        $code = strtoupper(trim($q));
        if (StockCodeGenerator::looksLikeBarcode($code) && ! StockCodeGenerator::isValidBarcode($code)) {
            return "{$code} didn't scan correctly (its check digit doesn't match). Scan it again.";
        }

        $unit = StockUnit::findByCode($code);
        if (! $unit || $unit->status === StockUnitStatus::InWarehouse) {
            return null;
        }

        return $unit->status === StockUnitStatus::Shipping
            ? "{$unit->unit_code} is in Shipping (since {$unit->shipped_at?->local()->format('d M Y, H:i')})."
            : "{$code} is not in the warehouse: its status is {$unit->status->label()}. Items appear here only after their label printing is confirmed.";
    }
}

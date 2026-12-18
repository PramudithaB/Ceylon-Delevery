<?php

namespace App\Http\Controllers\Admin\Stock;

use App\Enums\StockUnitStatus;
use App\Http\Controllers\Admin\Stock\Concerns\ListsOrderRecords;
use App\Http\Controllers\Admin\Stock\Concerns\PresentsScans;
use App\Http\Controllers\Controller;
use App\Models\StockUnit;
use App\Services\Orders\ShippingService;
use App\Support\Filters\Period;
use App\Support\LocalTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Returned, Rescheduled and Successfully Delivered: parcels with that delivery outcome. */
class DeliveryOutcomeController extends Controller
{
    use ListsOrderRecords, PresentsScans;

    /** status => [page title, subtitle, time column, Admin relation, icon] */
    public const PAGES = [
        'returned' => ['Returned', 'Parcels scanned back from delivery, or from Rescheduled in Return mode', 'returned_at', 'returner', 'bi-arrow-return-left'],
        'rescheduled' => ['Rescheduled', 'Parcels scanned in Rescheduled mode, to be delivered later', 'rescheduled_at', 'rescheduler', 'bi-calendar-event'],
        'delivered' => ['Successfully Delivered', 'Parcels whose delivery an Admin confirmed', 'delivered_at', 'deliverer', 'bi-check2-circle'],
    ];

    public function returned(Request $request): View
    {
        return $this->page($request, StockUnitStatus::Returned);
    }

    public function rescheduled(Request $request): View
    {
        return $this->page($request, StockUnitStatus::Rescheduled);
    }

    /**
     * Scanner on Rescheduled: To Shipping (RESCHEDULED → SHIPPING) or Return (RESCHEDULED → RETURNED).
     * Only parcels that are Rescheduled now are moved; everything else is refused and logged.
     */
    public function rescheduledScan(Request $request, ShippingService $shipping): JsonResponse|RedirectResponse
    {
        $this->authorize('update', StockUnit::class);
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:64'],
            'mode' => ['required', Rule::in([StockUnitStatus::Shipping->value, StockUnitStatus::Returned->value])],
        ], ['mode.required' => 'Choose To Shipping or Return before scanning.', 'mode.in' => 'Choose To Shipping or Return before scanning.']);

        return $this->scanResponse($request, $shipping->scan(
            (string) ($data['code'] ?? ''), StockUnitStatus::from($data['mode']), $request->user(), from: StockUnitStatus::Rescheduled,
        ));
    }

    public function delivered(Request $request): View
    {
        return $this->page($request, StockUnitStatus::Delivered);
    }

    private function page(Request $request, StockUnitStatus $status): View
    {
        $this->authorize('viewAny', StockUnit::class);
        [$title, $subtitle, $column, $admin, $icon] = self::PAGES[$status->value];
        $filters = $this->listFilters($request);
        $all = StockUnit::where('status', $status->value)->whereNotNull('order_number');

        return view('admin.stock.outcomes.index', [
            'status' => $status,
            'title' => $title,
            'subtitle' => $subtitle,
            'icon' => $icon,
            'route' => 'admin.'.$status->value.'.index',
            'units' => $this->listQuery($status, $filters, $column)
                ->with(['batch:id,batch_code', "{$admin}:id,name", 'rider:id,name'])->paginate(50)->withQueryString(),
            'filters' => $filters,
            'cities' => $this->citiesIn($status),
            'riders' => $this->riderOptions(),
            'total' => (clone $all)->count(),
            'today' => (clone $all)->where($column, '>=', LocalTime::today())->count(),
            'cod' => $status === StockUnitStatus::Delivered ? (string) ((clone $all)->sum('cod_amount')) : null,
            // The filters (dates by this status's own date: delivered_at, returned_at, rescheduled_at) applied to the cards too.
            'selected' => $filters ? [
                'count' => $this->listQuery($status, $filters, $column)->reorder()->count(),
                'cod' => (string) $this->listQuery($status, $filters, $column)->reorder()->sum('cod_amount'),
                'label' => Period::presetFor($filters['from'] ?? null, $filters['to'] ?? null)
                    ? Period::PRESETS[Period::presetFor($filters['from'] ?? null, $filters['to'] ?? null)]
                    : (isset($filters['from']) || isset($filters['to']) ? trim(($filters['from'] ?? '…').' – '.($filters['to'] ?? '…')) : 'Filtered'),
            ] : null,
        ]);
    }
}

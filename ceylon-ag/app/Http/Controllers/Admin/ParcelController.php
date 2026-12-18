<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ParcelStatus;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ParcelRequest;
use App\Models\Parcel;
use App\Models\Product;
use App\Models\User;
use App\Services\ParcelService;
use App\Support\Filters\ParcelFilter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ParcelController extends Controller
{
    public function __construct(private readonly ParcelService $parcels) {}

    public function index(Request $request): View
    {
        $this->authorize('create', Parcel::class); // Admin-only screen

        $filter = ParcelFilter::fromRequest($request);
        $parcels = $filter->query()
            ->with(['deliveryMan:id,name', 'items:id,parcel_id,product_name,quantity'])
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $counts = Parcel::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('admin.parcels.index', [
            'parcels' => $parcels,
            'filters' => $filter->all(),
            'counts' => $counts,
            'deliveryMen' => $this->deliveryMen(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Parcel::class);

        return view('admin.parcels.form', [
            'parcel' => new Parcel([
                'payment_method' => PaymentMethod::Cod,
                'delivery_fee' => config('courier.default_delivery_fee'),
            ]),
            'products' => $this->products(),
            'orderEditable' => true,
        ]);
    }

    public function store(ParcelRequest $request): RedirectResponse
    {
        $parcel = $this->parcels->create($request->validated(), $request->user());

        $message = "Parcel {$parcel->tracking_number} created.";

        return $request->boolean('print_label')
            ? redirect()->route('admin.parcels.label', $parcel)->with('status', $message)
            : redirect()->route('admin.parcels.show', $parcel)->with('status', $message);
    }

    public function show(Parcel $parcel): View
    {
        $this->authorize('view', $parcel);

        $parcel->load([
            'items', 'customer', 'creator:id,name', 'deliveryMan:id,name,phone', 'warehouse',
            'payments.collector:id,name', 'attempts.deliveryMan:id,name',
            'assignments.deliveryMan:id,name', 'assignments.assigner:id,name',
            'statusHistory.user:id,name', 'statusHistory.warehouse:id,name',
            'scanEvents.user:id,name',
        ]);

        return view('admin.parcels.show', [
            'parcel' => $parcel,
            'timeline' => $this->timeline($parcel),
            'orderEditable' => $this->parcels->orderIsEditable($parcel),
        ]);
    }

    public function edit(Parcel $parcel): View|RedirectResponse
    {
        $this->authorize('update', $parcel);

        if ($parcel->status->isFinal()) {
            return redirect()->route('admin.parcels.show', $parcel)->with('error', 'A '.$parcel->status->label().' parcel cannot be edited.');
        }

        return view('admin.parcels.form', [
            'parcel' => $parcel->load('items'),
            'products' => $this->products($parcel),
            'orderEditable' => $this->parcels->orderIsEditable($parcel),
        ]);
    }

    public function update(ParcelRequest $request, Parcel $parcel): RedirectResponse
    {
        $this->parcels->update($parcel, $request->validated(), $request->user());

        return redirect()->route('admin.parcels.show', $parcel)->with('status', 'Parcel updated.');
    }

    public function cancel(Request $request, Parcel $parcel): RedirectResponse
    {
        $this->authorize('delete', $parcel);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $this->parcels->cancel($parcel, $data['reason'], $request->user());

        return redirect()->route('admin.parcels.show', $parcel)->with('status', 'Parcel cancelled.');
    }

    public function label(Request $request, Parcel $parcel): View
    {
        $this->authorize('printLabel', $parcel);
        $this->parcels->markLabelPrinted($parcel, $request->user());

        return view('admin.parcels.label', ['parcels' => collect([$parcel->load('items')])]);
    }

    /** Several labels in one print job, one 4×6 page each. */
    public function labels(Request $request): View
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:100'], 'ids.*' => ['integer']]);
        $parcels = Parcel::with('items')->whereIn('id', $data['ids'])->orderBy('id')->get();

        foreach ($parcels as $parcel) {
            $this->authorize('printLabel', $parcel);
            $this->parcels->markLabelPrinted($parcel, $request->user());
        }

        return view('admin.parcels.label', ['parcels' => $parcels]);
    }

    /** CSV (opens in Excel), using the same filters as the list. */
    public function export(Request $request): StreamedResponse
    {
        $this->authorize('export', Parcel::class);
        $query = ParcelFilter::fromRequest($request)->query()->with(['deliveryMan:id,name', 'items'])->orderBy('id');

        $filename = 'ceylon-ag-parcels-'.now()->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Sinhala/Tamil text correctly
            fputcsv($out, [
                'Tracking Number', 'Created', 'Status', 'Customer', 'Phone', 'Alt Phone', 'Address', 'City', 'District',
                'Products', 'Subtotal', 'Delivery Fee', 'Discount', 'Total', 'Payment Method', 'COD Amount',
                'Amount Paid', 'Payment Status', 'Delivery Man', 'Attempts', 'Delivered At',
            ]);

            $query->chunk(500, function (Collection $chunk) use ($out): void {
                foreach ($chunk as $p) {
                    fputcsv($out, array_map([$this, 'csvSafe'], [
                        $p->tracking_number, $p->created_at->format('Y-m-d H:i'), $p->status->label(),
                        $p->recipient_name, $p->recipient_phone, $p->recipient_alt_phone, $p->delivery_address,
                        $p->city, $p->district,
                        $p->items->map(fn ($i) => "{$i->product_name} x{$i->quantity}")->implode('; '),
                        $p->subtotal, $p->delivery_fee, $p->discount, $p->total_amount, $p->payment_method->label(),
                        $p->cod_amount, $p->amount_paid, $p->payment_status->label(), $p->deliveryMan?->name,
                        $p->attempts_count, $p->delivered_at?->format('Y-m-d H:i'),
                    ]));
                }
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Stop spreadsheet formula injection from customer-typed text (=, +, -, @ at the start). */
    public function csvSafe(mixed $value): mixed
    {
        return is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)
            ? "'".$value
            : $value;
    }

    // Helpers

    private function deliveryMen(): Collection
    {
        return User::deliveryMen()->orderBy('name')->get(['id', 'name', 'is_active', 'status']);
    }

    /** Active products (unpriced ones show as unavailable), plus any already on this parcel. */
    private function products(?Parcel $parcel = null): Collection
    {
        $existing = $parcel?->items->pluck('product_id')->all() ?? [];

        return Product::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $existing))
            ->orderBy('name')
            ->get();
    }

    /** Status changes and scans merged into one newest-first timeline. */
    private function timeline(Parcel $parcel): Collection
    {
        $status = $parcel->statusHistory->map(fn ($h) => [
            'at' => $h->created_at,
            'title' => $h->to_status->label(),
            'status' => $h->to_status,
            'icon' => match ($h->to_status) {
                ParcelStatus::Created => 'bi-plus-lg',
                ParcelStatus::LabelPrinted => 'bi-upc',
                ParcelStatus::AtWarehouse, ParcelStatus::ReturnedToWarehouse => 'bi-building',
                ParcelStatus::Assigned => 'bi-person-check',
                ParcelStatus::OutForDelivery => 'bi-truck',
                ParcelStatus::Delivered => 'bi-check2-all',
                ParcelStatus::ReturnPending => 'bi-arrow-return-left',
                ParcelStatus::Cancelled => 'bi-x-lg',
            },
            'user' => $h->user?->name,
            'location' => $h->warehouse?->name ?? $h->location,
            'notes' => $h->notes,
        ]);

        $scans = $parcel->scanEvents->map(fn ($s) => [
            'at' => $s->scanned_at,
            'title' => 'Scan: '.$s->scan_type->label(),
            'status' => null,
            'icon' => 'bi-upc-scan',
            'user' => $s->user?->name,
            'location' => $s->location,
            'notes' => $s->notes,
        ]);

        return $status->concat($scans)->sortByDesc('at')->values();
    }
}

<?php

namespace App\Http\Controllers\Admin\Stock;

use App\Enums\ImportBatchStatus;
use App\Enums\PrintJobStatus;
use App\Enums\StockUnitStatus;
use App\Http\Controllers\Controller;
use App\Models\StockImportBatch;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Models\User;
use App\Support\Filters\Period;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Bulk Order History (Admins only): every saved Bulk Order Entry batch, kept for good,
 * with its parcels, print confirmations and status history. Read only: printing or
 * downloading from here never creates parcels or codes and never changes a status.
 */
class BulkOrderHistoryController extends Controller
{
    /** Batches whose parcels were saved (drafts that were never saved are not history). */
    public const SAVED = [
        ImportBatchStatus::PendingPrint, ImportBatchStatus::Printing, ImportBatchStatus::PrintFailed,
        ImportBatchStatus::Printed, ImportBatchStatus::Cancelled,
    ];

    public function index(Request $request): View
    {
        $this->authorize('viewAny', StockImportBatch::class);
        $period = Period::fromRequest($request, 'all');
        $data = $request->validate([
            'admin' => ['nullable', 'integer'],
            'print' => ['nullable', 'in:pending,confirmed'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $q = trim($data['q'] ?? '');

        $batches = self::saved()
            ->when($period->from, fn ($b, $d) => $b->where('created_at', '>=', $d))
            ->when($period->to, fn ($b, $d) => $b->where('created_at', '<', $d))
            ->when($data['admin'] ?? null, fn ($b, $id) => $b->where('created_by', $id))
            ->when(($data['print'] ?? null) === 'confirmed', fn ($b) => $b->where('status', ImportBatchStatus::Printed->value))
            ->when(($data['print'] ?? null) === 'pending', fn ($b) => $b->needsPrinting())
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('batch_code', 'like', '%'.strtoupper($q).'%')
                ->orWhereHas('units', fn ($u) => $u->where('order_number', $q)->orWhere('waybill_code', strtoupper($q))
                    ->orWhere('unit_code', strtoupper($q))->orWhere('customer_name', 'like', '%'.$q.'%'))))
            ->with(['creator:id,name', 'printer:id,name'])
            ->withCount([
                'units as parcels',
                'units as printed' => fn ($u) => $u->whereNotNull('printed_at'),
                'units as in_warehouse' => fn ($u) => $u->where('status', StockUnitStatus::InWarehouse->value),
                'units as out' => fn ($u) => $u->where('status', StockUnitStatus::Shipping->value),
                'units as delivered' => fn ($u) => $u->where('status', StockUnitStatus::Delivered->value),
                'units as returned' => fn ($u) => $u->whereIn('status', [StockUnitStatus::Returned->value, StockUnitStatus::Rescheduled->value]),
            ])
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.stock.history.index', [
            'batches' => $batches,
            'period' => $period,
            'filters' => array_filter(['admin' => $data['admin'] ?? null, 'print' => $data['print'] ?? null, 'q' => $q]),
            'admins' => User::whereIn('id', self::saved()->select('created_by'))->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(Request $request, StockImportBatch $batch): View
    {
        $this->authorize('view', $batch);
        abort_unless(in_array($batch->status, self::SAVED, true), 404);
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'max:40'],
            'tab' => ['nullable', 'in:parcels,history'],
        ]);
        $q = trim($data['q'] ?? '');
        $status = StockUnitStatus::tryFrom((string) ($data['status'] ?? ''));
        $tab = $data['tab'] ?? 'parcels';

        // Deleted parcels are kept (soft deleted) and still belong to the batch.
        $units = StockUnit::withTrashed()->where('stock_import_batch_id', $batch->id);
        $counts = (clone $units)->withoutTrashed()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('admin.stock.history.show', [
            'batch' => $batch->load(['creator:id,name', 'printer:id,name', 'printJobs.opener:id,name', 'printJobs.confirmer:id,name']),
            'tab' => $tab,
            'q' => $q,
            'status' => $status,
            'counts' => $counts,
            'deleted' => (clone $units)->onlyTrashed()->count(),
            'printed' => (clone $units)->withoutTrashed()->whereNotNull('printed_at')->count(),
            'openJob' => $batch->printJobs->firstWhere('status', PrintJobStatus::Printing),
            'parcels' => $tab === 'parcels' ? (clone $units)
                ->when($status, fn ($u) => $u->where('status', $status->value))
                ->when($q !== '', fn ($u) => $this->search($u, $q))
                ->with('rider:id,name')->orderBy('id')->paginate(50)->withQueryString() : null,
            'history' => $tab === 'history' ? StockMovement::query()
                ->whereIn('stock_unit_id', (clone $units)->select('id'))
                ->when($q !== '', fn ($m) => $m->whereIn('stock_unit_id', $this->search(clone $units, $q)->select('id')))
                ->with(['unit' => fn ($u) => $u->withTrashed()->select('id', 'unit_code', 'order_number', 'customer_name'), 'user:id,name'])
                ->latest('created_at')->latest('id')->paginate(50)->withQueryString() : null,
        ]);
    }

    private function search(Builder $units, string $q): Builder
    {
        $code = strtoupper($q);

        return $units->where(fn ($w) => $w->where('unit_code', $code)->orWhere('waybill_code', $code)->orWhere('barcode', $code)
            ->orWhere('order_number', 'like', '%'.$q.'%')->orWhere('customer_name', 'like', '%'.$q.'%')
            ->orWhere('customer_phone', 'like', '%'.$q.'%')->orWhere('customer_phone_2', 'like', '%'.$q.'%')
            ->orWhere('city', 'like', '%'.$q.'%'));
    }

    /** Bulk Order Entry batches that were saved. */
    private static function saved(): Builder
    {
        return StockImportBatch::query()
            ->where('kind', StockImportBatch::KIND_ORDERS)
            ->whereIn('status', array_map(fn ($s) => $s->value, self::SAVED))
            ->where('units_created', '>', 0);
    }
}

<?php

namespace App\Http\Controllers\Admin\Stock;

use App\Http\Controllers\Controller;
use App\Models\Parcel;
use App\Models\StockUnit;
use App\Services\Orders\ItemDeleter;
use App\Services\Stock\StockCodeGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class StockUnitController extends Controller
{
    /** Admin delete of one record (a soft delete). Asks for confirmation first in the page. */
    public function destroy(Request $request, StockUnit $unit, ItemDeleter $deleter): RedirectResponse
    {
        $this->authorize('delete', $unit);
        $data = $request->validate([
            'confirm' => ['required', 'in:'.$unit->unit_code],
            'reason' => ['nullable', 'string', 'max:255'],
        ], ['confirm.required' => 'Confirm the delete.', 'confirm.in' => 'Confirm the delete of '.$unit->unit_code.'.']);

        $status = $unit->status;
        $deleter->delete($unit, $request->user(), $data['reason'] ?? null);
        $unit->refresh();

        return back()->with('status', "{$unit->unit_code} (order {$unit->deleted_order_number}) was deleted. It stays in the audit log; its order number can be entered again.")
            ->with('deleted_from', $status->value);
    }

    /** Delete the selected records: all of them or, if any one cannot be deleted, none. */
    public function bulkDestroy(Request $request, ItemDeleter $deleter): RedirectResponse
    {
        $this->authorize('deleteAny', StockUnit::class);
        $data = $request->validate([
            'units' => ['required', 'array', 'min:1', 'max:500'],
            'units.*' => ['integer', 'distinct'],
            'expected' => ['required', 'integer'],
            'reason' => ['nullable', 'string', 'max:255'],
            'confirm' => ['accepted'],
        ], [
            'units.required' => 'Select the records to delete.',
            'confirm.accepted' => 'Tick the box to confirm the delete.',
        ]);
        if ((int) $data['expected'] !== count($data['units'])) {
            return back()->withErrors(['unit' => 'The selection changed. Nothing was deleted; check the selection and try again.']);
        }

        $n = $deleter->deleteMany($data['units'], $request->user(), $data['reason'] ?? null);

        return back()->with('status', number_format($n).' '.Str::plural('record', $n).' deleted. They stay in the audit log with their history; their order numbers can be entered again.');
    }

    /** Scan or type any code: item barcode, Item ID, Waybill ID, or a parcel's tracking number. */
    public function lookup(Request $request): View|RedirectResponse
    {
        $this->authorize('viewAny', StockUnit::class);

        $data = $request->validate(['code' => ['nullable', 'string', 'max:50']]);
        $code = strtoupper(trim((string) ($data['code'] ?? '')));

        if ($code === '') {
            return view('admin.stock.units.lookup', ['code' => '', 'message' => null]);
        }

        if ($unit = StockUnit::findByCode($code)) {
            return redirect()->route('admin.stock-units.show', $unit);
        }

        if ($parcel = Parcel::findByCode($code)) {
            return redirect()->route('admin.parcels.show', $parcel);
        }

        $message = StockCodeGenerator::looksLikeBarcode($code) && ! StockCodeGenerator::isValidBarcode($code)
            ? "{$code} didn't read correctly (its check digit doesn't match). Scan it again or type the Item ID instead."
            : "Nothing found for {$code}.";

        return view('admin.stock.units.lookup', ['code' => $code, 'message' => $message]);
    }

    public function show(StockUnit $unit): View
    {
        $this->authorize('view', $unit);

        $unit->load([
            'product:id,name,sku,size', 'batch:id,batch_code,source,original_filename',
            'parcel:id,tracking_number,status', 'movements.user:id,name', 'scans',
        ]);

        return view('admin.stock.units.show', compact('unit'));
    }
}

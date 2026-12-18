<?php

namespace App\Http\Controllers\Admin\Stock\Concerns;

use App\Enums\StockScanResult;
use App\Models\StockUnit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The answer to one scanner-box scan: JSON for the page, or a redirect without JavaScript. */
trait PresentsScans
{
    /** @param  array{result: StockScanResult, message: string, unit: ?StockUnit}  $scan */
    private function scanResponse(Request $request, array $scan): JsonResponse|RedirectResponse
    {
        $ok = $scan['result'] === StockScanResult::Ok;

        if (! $request->expectsJson()) {
            return back()->with($ok ? 'status' : 'error', $scan['message']);
        }

        $unit = $scan['unit'];

        return response()->json([
            'ok' => $ok,
            'result' => $scan['result']->value,
            'label' => $scan['result']->label(),
            'message' => $scan['message'],
            'unit' => $unit ? [
                'item_id' => $unit->unit_code,
                'waybill_id' => $unit->waybill_code,
                'barcode' => $unit->barcode,
                'rider' => $unit->rider?->name,
                'order_number' => $unit->order_number ?? $unit->deleted_order_number,
                'customer_name' => $unit->customer_name,
                'address' => $unit->customer_address,
                'city' => $unit->city,
                'phone' => $unit->customer_phone,
                'description' => $unit->order_description ?? $unit->product?->name,
                'cod_amount' => $unit->cod_amount === null ? null : number_format((float) $unit->cod_amount, 2),
                'status' => $unit->status->label(),
                'status_value' => $unit->status->value,
                'shipped_at' => $unit->shipped_at?->local()->format('d M Y, H:i'),
                'url' => $unit->trashed() ? null : route('admin.stock-units.show', $unit),
            ] : null,
        ]);
    }
}

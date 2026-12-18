<?php

namespace App\Http\Controllers\Admin;

use App\Enums\StockUnitStatus;
use App\Http\Controllers\Controller;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\Riders\ReconciliationService;
use App\Services\Riders\RiderDay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Rider Reconciliation (Admins only): pick a rider and a date, scan back the parcels that
 * weren't delivered (Returned / Rescheduled), confirm the rest as Delivered, and see the
 * COD of the delivered parcels and what the rider still has to hand over for that day.
 */
class ReconciliationController extends Controller
{
    public function index(Request $request, RiderDay $days): View
    {
        $this->authorize('viewAny', StockUnit::class);
        $day = RiderDay::day($request->query('day'));
        $riders = self::riders();
        $rider = $riders->firstWhere('id', (int) $request->query('rider'));

        return view('admin.reconciliation.index', [
            'riders' => $riders,
            'rider' => $rider,
            'day' => $day,
            'summary' => $rider ? $days->summary($rider, $day) : null,
            'parcels' => $rider ? $days->parcels($rider->id, $day)->with(['codCollections' => fn ($q) => $q->whereNotNull('active_key')])
                ->orderByRaw("CASE status WHEN 'shipping' THEN 0 WHEN 'returned' THEN 1 WHEN 'rescheduled' THEN 2 ELSE 3 END")->orderBy('assigned_at')->get() : collect(),
        ]);
    }

    /** One barcode, Returned or Rescheduled mode. JSON for the scanner. */
    public function scan(Request $request, ReconciliationService $service, RiderDay $days): JsonResponse
    {
        $this->authorize('update', StockUnit::class);
        $data = $request->validate([
            'rider_id' => ['required', 'integer'],
            'day' => ['required', 'date_format:Y-m-d'],
            'code' => ['required', 'string', 'max:64'],
            'mode' => ['required', 'in:returned,rescheduled'],
        ]);
        $rider = self::riders()->firstWhere('id', (int) $data['rider_id']) ?? throw ValidationException::withMessages(['rider_id' => 'Choose a rider from the list.']);
        $day = RiderDay::day($data['day']);

        $r = $service->scan($rider, $day, $data['code'], StockUnitStatus::from($data['mode']), $request->user());
        $s = $days->summary($rider, $day);

        return response()->json([
            'ok' => $r['ok'], 'result' => $r['result'], 'message' => $r['message'],
            'unit' => $r['unit'] ? $r['unit']->only(['unit_code', 'customer_name', 'cod_amount']) + ['status' => $r['unit']->status->value] : null,
            'summary' => collect($s)->except(['rider', 'status'])->all() + ['status' => $s['status']['label'], 'status_color' => $s['status']['color']],
        ], $r['ok'] ? 200 : 422);
    }

    public function confirmDelivered(Request $request, ReconciliationService $service): RedirectResponse
    {
        $this->authorize('update', StockUnit::class);
        $data = $request->validate([
            'rider_id' => ['required', 'integer'],
            'day' => ['required', 'date_format:Y-m-d'],
            'expected' => ['required', 'integer', 'min:0'],
            'confirm' => ['accepted'],
        ], ['confirm.accepted' => 'Tick the box to confirm.']);
        $rider = self::riders()->firstWhere('id', (int) $data['rider_id']) ?? throw ValidationException::withMessages(['rider_id' => 'Choose a rider from the list.']);
        $day = RiderDay::day($data['day']);

        $r = $service->confirmDelivered($rider, $day, $request->user(), (int) $data['expected']);

        return redirect()->route('admin.reconciliation.index', ['rider' => $rider->id, 'day' => $day])
            ->with('status', "{$r['delivered']} ".str('parcel')->plural($r['delivered']).' confirmed Delivered'
                .($r['recorded'] ? "; cash COD recorded for {$r['recorded']}" : '').'. Record the money received on Finance.');
    }

    /** Approved Delivery Men (active ones first). Admins are never listed. */
    public static function riders()
    {
        return User::deliveryMen()->where('status', User::STATUS_APPROVED)->orderByDesc('is_active')->orderBy('name')->get(['id', 'name', 'is_active', 'role', 'status']);
    }
}

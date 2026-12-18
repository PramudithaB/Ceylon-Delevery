<?php

namespace App\Http\Controllers\Delivery;

use App\Http\Controllers\Controller;
use App\Models\CodCollection;
use App\Models\RiderAdjustment;
use App\Models\RiderSettlement;
use App\Services\Finance\FinanceCalculator;
use App\Support\Filters\Period;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** My Money: what the rider collected, handed over and still owes. Their own records only. */
class RiderMoneyController extends Controller
{
    public function index(Request $request, FinanceCalculator $finance): View
    {
        $rider = $request->user();
        $b = $finance->riderBalances([$rider->id])[$rider->id];
        $period = Period::fromRequest($request, 'all');
        $in = fn ($q, string $col) => $q->when($period->from, fn ($q, $d) => $q->where($col, '>=', $d))->when($period->to, fn ($q, $d) => $q->where($col, '<', $d));

        return view('delivery.money', [
            'period' => $period,
            'balance' => array_map(fn ($c) => Money::fromCents($c), $b),
            'status' => FinanceCalculator::paymentStatus($b['balance'], $b['settled'], $b['held']),
            // Totals for the chosen dates: collections by when collected, handovers by the handover date.
            'periodCollected' => Money::fromCents(FinanceCalculator::cents($in(CodCollection::where('rider_id', $rider->id)->counting(), 'collected_at')->sum('collected_amount'))),
            'periodHanded' => Money::fromCents(FinanceCalculator::cents($in(RiderSettlement::received()->where('rider_id', $rider->id), 'received_at')->sum('amount'))),
            'collections' => $in(CodCollection::where('rider_id', $rider->id), 'collected_at')->with('unit:id,unit_code,order_number,customer_name')->latest('collected_at')->latest('id')->paginate(20, ['*'], 'collections')->withQueryString(),
            'settlements' => $in(RiderSettlement::where('rider_id', $rider->id), 'received_at')->with('receiver:id,name')->latest('received_at')->limit(50)->get(),
            'adjustments' => $in(RiderAdjustment::where('rider_id', $rider->id), 'created_at')->with('unit:id,unit_code')->latest()->limit(20)->get(),
        ]);
    }
}

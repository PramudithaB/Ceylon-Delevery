<?php

namespace App\Http\Controllers\Delivery;

use App\Enums\CollectionStatus;
use App\Enums\StockUnitStatus;
use App\Http\Controllers\Controller;
use App\Models\CodCollection;
use App\Models\StockUnit;
use App\Services\Finance\FinanceCalculator;
use App\Services\Riders\RiderStats;
use App\Support\LocalTime;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The rider's own dashboard: every figure is limited to the logged-in rider. */
class DashboardController extends Controller
{
    public function index(Request $request, RiderStats $stats, FinanceCalculator $finance): View
    {
        $rider = $request->user();
        $today = ($stats->day(LocalTime::today(), [$rider->id])[$rider->id] ?? []) + ['assigned' => 0, 'delivered' => 0, 'returned' => 0, 'rescheduled' => 0, 'pending' => 0];
        $pending = StockUnit::where('rider_id', $rider->id)->whereNotNull('order_number')->where('status', StockUnitStatus::Shipping->value);
        $collectedToday = CodCollection::where('rider_id', $rider->id)->where('collected_at', '>=', LocalTime::today());

        return view('delivery.dashboard', [
            'today' => $today,
            'toCollect' => Money::fromCents(FinanceCalculator::cents((clone $pending)->sum('cod_amount'))),
            'collectedToday' => Money::fromCents(FinanceCalculator::cents((clone $collectedToday)->counting()->sum('collected_amount'))),
            'awaitingToday' => (clone $collectedToday)->where('status', CollectionStatus::PendingVerification->value)->count(),
            'outstanding' => Money::fromCents($finance->riderBalance($rider->id)),
            'next' => (clone $pending)->orderBy('assigned_at')->limit(5)->get(),
        ]);
    }
}

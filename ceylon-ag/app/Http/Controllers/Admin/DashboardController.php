<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Parcel;
use App\Models\User;
use App\Services\DashboardMetrics;
use App\Services\Orders\DeliveryTotals;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, DashboardMetrics $metrics, DeliveryTotals $deliveries): View
    {
        $pendingRegistrations = User::query()
            ->where('role', User::ROLE_DELIVERY_MAN)
            ->where('status', User::STATUS_PENDING)
            ->orderByDesc('created_at')
            ->get();

        $recentParcels = Parcel::with('deliveryMan:id,name')->latest('id')->limit(6)->get();

        return view('admin.dashboard', [
            'm' => $metrics->for($request->integer('days', 30)),
            'ranges' => DashboardMetrics::RANGES,
            'orders' => $deliveries->get(),
            'pendingRegistrations' => $pendingRegistrations,
            'recentParcels' => $recentParcels,
        ]);
    }
}

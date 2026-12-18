<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Models\RiderAdjustment;
use App\Models\User;
use App\Services\Finance\FinanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Manual, audited changes to what a rider owes. Corrected by reversal, never edited. */
class AdjustmentController extends Controller
{
    public function store(Request $request, FinanceService $finance): RedirectResponse
    {
        $this->authorize('create', RiderAdjustment::class);
        $data = $request->validate([
            'rider_id' => ['required', 'integer'],
            'direction' => ['required', 'in:charge,credit'],
            'amount' => ['required', 'decimal:0,2', 'gt:0', 'max:9999999.99'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $rider = User::deliveryMen()->findOrFail($data['rider_id']);
        $amount = ($data['direction'] === 'credit' ? '-' : '').number_format((float) $data['amount'], 2, '.', '');
        $finance->adjust($rider, $amount, $data['reason'], $request->user());

        return back()->with('status', 'Adjustment recorded.');
    }

    public function reverse(Request $request, RiderAdjustment $adjustment, FinanceService $finance): RedirectResponse
    {
        $this->authorize('update', $adjustment);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];
        $finance->reverse($adjustment, $request->user(), $reason);

        return back()->with('status', 'Adjustment reversed. Both entries stay in the history.');
    }
}

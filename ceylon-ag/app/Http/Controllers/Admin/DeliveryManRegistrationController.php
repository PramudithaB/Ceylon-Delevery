<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeliveryManRegistrationController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function approve(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isDeliveryMan(), 404);
        $this->authorize('approve', $user);

        DB::transaction(function () use ($request, $user): void {
            $user->forceFill([
                'status' => User::STATUS_APPROVED,
                'is_active' => true,
                'approved_at' => now(),
                'approved_by' => $request->user()->id,
            ])->save();

            $this->audit->changes('delivery_man.approved', $user);
        });

        return back()->with('status', 'Delivery Man registration approved.');
    }

    public function reject(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isDeliveryMan(), 404);
        $this->authorize('deactivate', $user);

        DB::transaction(function () use ($user): void {
            $user->forceFill([
                'status' => User::STATUS_REJECTED,
                'is_active' => false,
            ])->save();

            $this->audit->changes('delivery_man.rejected', $user);
        });

        return back()->with('status', 'Delivery Man registration rejected.');
    }
}

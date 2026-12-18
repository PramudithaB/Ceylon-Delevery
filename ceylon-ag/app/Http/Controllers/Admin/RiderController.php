<?php

namespace App\Http\Controllers\Admin;

use App\Enums\StockUnitStatus;
use App\Http\Controllers\Controller;
use App\Models\CodCollection;
use App\Models\RiderAdjustment;
use App\Models\RiderAssignment;
use App\Models\RiderSettlement;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Finance\FinanceCalculator;
use App\Services\Riders\RiderStats;
use App\Support\LocalTime;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Rider Management: Delivery Man accounts, their parcels and money. Approve and reject use
 * the existing DeliveryManRegistrationController; this adds the list, profile, edit and
 * activate / deactivate. Admins only (admin middleware + UserPolicy).
 */
class RiderController extends Controller
{
    public const STATUSES = ['pending' => 'Pending approval', 'active' => 'Active', 'inactive' => 'Deactivated', 'rejected' => 'Rejected'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request, RiderStats $stats, FinanceCalculator $finance): View
    {
        $this->authorize('viewAny', User::class);
        $dates = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $filters = array_filter([
            'q' => trim((string) $request->query('q')) ?: null,
            'status' => array_key_exists((string) $request->query('status'), self::STATUSES) ? $request->query('status') : null,
            'from' => $dates['from'] ?? null,
            'to' => $dates['to'] ?? null,
        ]);

        $riders = User::deliveryMen()
            ->when($filters['q'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")))
            ->when($filters['status'] ?? null, fn ($q, $status) => match ($status) {
                'pending' => $q->where('status', User::STATUS_PENDING),
                'rejected' => $q->where('status', User::STATUS_REJECTED),
                'active' => $q->where('status', User::STATUS_APPROVED)->where('is_active', true),
                'inactive' => $q->where('status', User::STATUS_APPROVED)->where('is_active', false),
            })
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->orderBy('name')
            ->paginate(25)->withQueryString();

        $ids = $riders->pluck('id')->all();
        $all = User::deliveryMen();

        // With dates: what each rider did in that range (by each status's own date). Without: current totals.
        $ranged = isset($filters['from']) || isset($filters['to']);
        $counts = $stats->current($ids);
        if ($ranged) {
            $from = isset($filters['from']) ? LocalTime::startOfDay($filters['from']) : LocalTime::startOfDay('2000-01-01');
            $to = isset($filters['to']) ? LocalTime::dayRange($filters['to'])[1] : LocalTime::dayRange()[1];
            foreach ($stats->range($from, $to, $ids) as $id => $r) {
                $counts[$id] = array_merge($counts[$id] ?? ['shipping' => 0], ['delivered' => $r['delivered'], 'returned' => $r['returned'], 'rescheduled' => $r['rescheduled']]);
            }
        }

        return view('admin.riders.index', [
            'riders' => $riders,
            'filters' => $filters,
            'ranged' => $ranged,
            'deletable' => collect($ids)->reject(fn ($id) => self::hasHistory($id))->values()->all(),
            'counts' => $counts,
            'balances' => $finance->riderBalances($ids),
            'summary' => [
                'total' => (clone $all)->count(),
                'pending' => (clone $all)->where('status', User::STATUS_PENDING)->count(),
                'active' => (clone $all)->active()->count(),
                'inactive' => (clone $all)->where('status', User::STATUS_APPROVED)->where('is_active', false)->count(),
                'out' => StockUnit::whereNotNull('rider_id')->where('status', StockUnitStatus::Shipping->value)->count(),
            ],
            'pending' => User::deliveryMen()->where('status', User::STATUS_PENDING)->oldest()->get(),
        ]);
    }

    public function show(User $rider, RiderStats $stats, FinanceCalculator $finance): View
    {
        abort_unless($rider->isDeliveryMan(), 404);
        $this->authorize('view', $rider);

        $balance = $finance->riderBalances([$rider->id])[$rider->id];
        $delivered = $finance->riderDelivered([$rider->id])[$rider->id] ?? ['count' => 0, 'expected' => 0];

        return view('admin.riders.show', [
            'rider' => $rider->load('approver:id,name'),
            'counts' => ($stats->current([$rider->id])[$rider->id] ?? []) + ['shipping' => 0, 'delivered' => 0, 'returned' => 0, 'rescheduled' => 0],
            'today' => ($stats->day(LocalTime::today(), [$rider->id])[$rider->id] ?? []) + ['assigned' => 0, 'delivered' => 0, 'returned' => 0, 'rescheduled' => 0, 'pending' => 0],
            'money' => [
                'expected' => Money::fromCents($delivered['expected']),
                'collected' => Money::fromCents($balance['collected']),
                'settled' => Money::fromCents($balance['settled']),
                'balance' => Money::fromCents($balance['balance']),
            ],
            'parcels' => StockUnit::where('rider_id', $rider->id)->whereNotNull('order_number')
                ->latest('assigned_at')->latest('id')->limit(10)->get(),
        ]);
    }

    public function update(Request $request, User $rider): RedirectResponse
    {
        abort_unless($rider->isDeliveryMan(), 404);
        $this->authorize('update', $rider);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users')->ignore($rider->id)],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]{7,20}$/'],
            'address' => ['nullable', 'string', 'max:500'],
        ], ['phone.regex' => 'Enter a valid phone number.']);

        DB::transaction(function () use ($rider, $data, $request) {
            $rider->fill($data)->save();
            $this->audit->changes('rider.updated', $rider, $request->user());
        });

        return back()->with('status', "{$rider->name}'s details were saved.");
    }

    public function deactivate(Request $request, User $rider): RedirectResponse
    {
        abort_unless($rider->isDeliveryMan(), 404);
        $this->authorize('deactivate', $rider);
        abort_unless($rider->status === User::STATUS_APPROVED, 422, 'Only approved riders can be deactivated.');

        DB::transaction(function () use ($rider, $request) {
            $rider->forceFill(['is_active' => false])->save();
            $this->audit->changes('rider.deactivated', $rider, $request->user());
        });

        $out = StockUnit::where('rider_id', $rider->id)->where('status', StockUnitStatus::Shipping->value)->count();

        return back()->with('status', "{$rider->name} is deactivated and can no longer log in or be given parcels."
            .($out ? " {$out} ".str('parcel')->plural($out).' are still out with them: reassign them on Assign Parcels.' : ''));
    }

    /**
     * Permanently delete a rider account, only if it has no history at all (for example a
     * registration request entered by mistake). A rider who ever had a parcel, a collection, a
     * handover or an adjustment is kept for accountability: deactivate them instead.
     */
    public function destroy(Request $request, User $rider): RedirectResponse
    {
        abort_unless($rider->isDeliveryMan(), 404);
        $this->authorize('delete', $rider);
        $request->validate(['confirm' => ['required', 'in:'.$rider->email]], ['confirm.*' => 'Confirm the delete of '.$rider->name.'.']);

        $this->deleteRiders(collect([$rider]), $request->user());

        return redirect()->route('admin.riders.index')->with('status', "{$rider->name}'s account was deleted. It had no parcels or money records; the delete is in the audit log.");
    }

    /** Delete several riders with no history (e.g. rejected registrations): all of them or none. */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'riders' => ['required', 'array', 'min:1', 'max:200'],
            'riders.*' => ['integer', 'distinct'],
            'confirm' => ['accepted'],
        ], ['riders.required' => 'Select the accounts to delete.', 'confirm.accepted' => 'Tick the box to confirm the delete.']);

        $riders = User::deliveryMen()->whereKey($data['riders'])->get();
        if ($riders->count() !== count($data['riders'])) {
            return back()->withErrors(['riders' => 'Some of the selected accounts no longer exist or are not riders. Nothing was deleted.']);
        }
        $riders->each(fn ($r) => $this->authorize('delete', $r));

        $this->deleteRiders($riders, $request->user());

        return back()->with('status', $riders->count().' '.str('account')->plural($riders->count()).' deleted. The deletes are in the audit log.');
    }

    /** @param  Collection<int, User>  $riders */
    private function deleteRiders(Collection $riders, User $by): void
    {
        $blocked = $riders->filter(fn (User $r) => self::hasHistory($r->id));
        if ($blocked->isNotEmpty()) {
            throw ValidationException::withMessages(['riders' => ($riders->count() > 1 ? 'Nothing was deleted. ' : '')
                .$blocked->pluck('name')->join(', ', ' and ').' '.($blocked->count() === 1 ? 'has' : 'have')
                .' parcel or money history, which must be kept. Deactivate instead: they can no longer log in or be given parcels, and their records stay.']);
        }

        try {
            DB::transaction(function () use ($riders, $by) {
                foreach ($riders as $r) {
                    $this->audit->log('rider.deleted', $r, old: $r->only(['name', 'email', 'phone', 'status', 'is_active', 'created_at']), user: $by);
                    DB::table('sessions')->where('user_id', $r->id)->delete();
                    $r->delete();
                }
            });
        } catch (QueryException) { // a record we did not check still points at the account
            throw ValidationException::withMessages(['riders' => 'Nothing was deleted: other records still refer to '.$riders->pluck('name')->join(', ').'. Deactivate instead.']);
        }
    }

    /** Any parcel (including deleted ones), assignment or money record for this rider. */
    public static function hasHistory(int $riderId): bool
    {
        return StockUnit::withTrashed()->where('rider_id', $riderId)->exists()
            || RiderAssignment::where('rider_id', $riderId)->exists()
            || CodCollection::where('rider_id', $riderId)->exists()
            || RiderSettlement::where('rider_id', $riderId)->exists()
            || RiderAdjustment::where('rider_id', $riderId)->exists()
            || collect(['delivery_assignments', 'delivery_attempts', 'delivery_man_settlements']) // older parcel module
                ->contains(fn ($t) => DB::table($t)->where('delivery_man_id', $riderId)->exists());
    }

    public function activate(Request $request, User $rider): RedirectResponse
    {
        abort_unless($rider->isDeliveryMan(), 404);
        $this->authorize('approve', $rider);
        abort_unless($rider->status === User::STATUS_APPROVED, 422, 'Approve the registration first.');

        DB::transaction(function () use ($rider, $request) {
            $rider->forceFill(['is_active' => true])->save();
            $this->audit->changes('rider.activated', $rider, $request->user());
        });

        return back()->with('status', "{$rider->name} is active again.");
    }
}

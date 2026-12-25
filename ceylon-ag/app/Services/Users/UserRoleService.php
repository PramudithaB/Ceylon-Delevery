<?php

namespace App\Services\Users;

use App\Enums\CollectionStatus;
use App\Enums\ParcelStatus;
use App\Enums\PaymentMethod;
use App\Enums\SettlementStatus;
use App\Enums\StockUnitStatus;
use App\Models\CodCollection;
use App\Models\DeliveryManSettlement;
use App\Models\Parcel;
use App\Models\Payment;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Finance\FinanceCalculator;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The only place an existing account's role changes (Admin ↔ Delivery Man).
 *
 *   Delivery Man → Admin   only an approved, active account with nothing outstanding as a rider,
 *                          so no parcel or cash is left with someone Finance can't select any more.
 *   Admin → Delivery Man   the account goes back to "Pending approval": it can't log in or be given
 *                          parcels until an Admin approves it like any registration.
 *
 * Nobody changes their own role and the last active Admin always stays. Each change is an
 * append-only audit row (who, from, to, when) and signs the account out everywhere.
 */
class UserRoleService
{
    public const ACTION = 'user.role_changed';

    public const ROLES = [User::ROLE_ADMIN => 'Admin', User::ROLE_DELIVERY_MAN => 'Delivery Man'];

    public function __construct(private readonly AuditLogger $audit, private readonly FinanceCalculator $finance) {}

    /** @throws ValidationException|AuthorizationException */
    public function change(User $target, string $role, User $by): User
    {
        if (! array_key_exists($role, self::ROLES)) {
            throw ValidationException::withMessages(['role' => 'Choose Admin or Delivery Man.']);
        }

        return DB::transaction(function () use ($target, $role, $by) {
            // Lock every Admin and the account first, in one order: two Admins demoting each other
            // at the same moment, or a parcel being assigned meanwhile, wait for each other here.
            $locked = User::where('role', User::ROLE_ADMIN)->orWhereIn('id', [$target->id, $by->id])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $user = $locked[$target->id] ?? throw ValidationException::withMessages(['role' => 'This account no longer exists.']);
            $actor = $locked[$by->id] ?? null;

            if (! $actor?->isAdmin() || ! $actor->isApproved()) {
                throw new AuthorizationException('Only an active Admin can change roles.');
            }
            if ($user->id === $actor->id) {
                throw new AuthorizationException('You cannot change your own role.');
            }
            if ($user->role === $role) {
                throw ValidationException::withMessages(['role' => "{$user->name} is already ".self::ROLES[$role].'.']);
            }

            $old = $user->only(['role', 'status', 'is_active']);
            if ($role === User::ROLE_ADMIN) {
                $this->assertCanBecomeAdmin($user);
                $user->forceFill(['role' => $role]);
            } else {
                $others = $locked->filter(fn (User $u) => $u->id !== $user->id && $u->isAdmin() && $u->isApproved());
                if ($others->isEmpty()) {
                    throw ValidationException::withMessages(['role' => 'The last active Admin cannot be changed to Delivery Man.']);
                }
                $user->forceFill([
                    'role' => $role, 'status' => User::STATUS_PENDING, 'is_active' => false,
                    'approved_at' => null, 'approved_by' => null,
                ]);
            }

            // Signed out everywhere, "remember me" included: the next login opens the right dashboard.
            $user->setRememberToken(Str::random(60));
            $user->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();

            $this->audit->log(self::ACTION, $user, $old, $user->only(['role', 'status', 'is_active']), $actor);

            return $user;
        });
    }

    private function assertCanBecomeAdmin(User $user): void
    {
        if (! $user->isApproved()) {
            throw ValidationException::withMessages(['role' => "{$user->name}'s account is not approved and active. Approve or activate it first; changing the role does not replace approval."]);
        }

        if ($open = $this->outstanding($user)) {
            throw ValidationException::withMessages(['role' => "{$user->name} still has work open as a rider: ".implode('; ', $open).'. Finish or reassign it first, then make them Admin.']);
        }
    }

    /** @return list<string> what must be finished before a rider can stop being a rider */
    private function outstanding(User $user): array
    {
        $parcels = fn (int $n) => $n.' '.Str::plural('parcel', $n);
        $out = StockUnit::where('rider_id', $user->id)->whereIn('status', [StockUnitStatus::Shipping->value, StockUnitStatus::Rescheduled->value])->count()
            + Parcel::where('assigned_to', $user->id)->whereIn('status', [ParcelStatus::Assigned->value, ParcelStatus::OutForDelivery->value, ParcelStatus::ReturnPending->value])->count();

        $uncollected = $this->finance->deliveredParcels()->where('rider_id', $user->id)->where('cod_amount', '>', 0)
            ->whereDoesntHave('codCollections', fn ($q) => $q->whereNotNull('active_key'))->count();
        $review = CodCollection::where('rider_id', $user->id)->whereNotNull('active_key')
            ->where(fn ($q) => $q->where('status', CollectionStatus::PendingVerification->value)->orWhere('review_status', 'pending'))->count();
        $balance = $this->finance->riderBalance($user->id);

        // Parcels created on the Parcels page keep their own payment records.
        $cash = FinanceCalculator::cents(Payment::where('collected_by', $user->id)->whereNull('settlement_id')
            ->whereIn('method', [PaymentMethod::Cod->value, PaymentMethod::Cash->value])->sum('amount'));
        $handins = DeliveryManSettlement::where('delivery_man_id', $user->id)->where('status', SettlementStatus::Submitted->value)->count();

        return array_values(array_filter([
            $out ? $parcels($out).' with them (Shipping or Rescheduled)' : null,
            $uncollected ? $parcels($uncollected).' delivered without a recorded COD payment' : null,
            $review ? $review.' COD '.Str::plural('payment', $review).' waiting for review' : null,
            $balance !== 0 ? 'a COD balance of '.Money::format(Money::fromCents($balance)).' not settled' : null,
            $cash !== 0 ? Money::format(Money::fromCents($cash)).' collected and not handed in' : null,
            $handins ? $handins.' '.Str::plural('settlement', $handins).' to verify' : null,
        ]));
    }
}

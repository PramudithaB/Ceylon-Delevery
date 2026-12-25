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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The only place an account gets or changes its role.
 *
 *   New registration       has no role ('pending'). An Admin assigns one: Admin is approved and active
 *                          at once (choosing it is the approval); Delivery Man still waits for the
 *                          existing Approve step before logging in or being given parcels.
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
    use LocksAccounts;

    public const ACTION = 'user.role_changed';

    /** The first role of a new registration. Separate, so it doesn't count as "was an Admin once". */
    public const ASSIGNED = 'user.role_assigned';

    public const ROLES = [User::ROLE_ADMIN => 'Admin', User::ROLE_DELIVERY_MAN => 'Delivery Man'];

    public function __construct(private readonly AuditLogger $audit, private readonly FinanceCalculator $finance) {}

    /** @throws ValidationException|AuthorizationException */
    public function change(User $target, string $role, User $by): User
    {
        return $this->locked($target, $role, $by, function (User $user, User $actor, Collection $locked) use ($role) {
            if ($user->needsRole()) {
                throw ValidationException::withMessages(['role' => "{$user->name} has no role yet. Use Assign role."]);
            }
            if ($user->role === $role) {
                throw ValidationException::withMessages(['role' => "{$user->name} is already ".self::ROLES[$role].'.']);
            }

            if ($role === User::ROLE_ADMIN) {
                $this->assertCanBecomeAdmin($user);
                $user->forceFill(['role' => $role]);
            } else {
                $this->assertAnotherAdmin($user, $locked, 'The last active Admin cannot be changed to Delivery Man.');
                $user->forceFill($this->awaitingApproval());
            }

            return self::ACTION;
        });
    }

    /**
     * Give a registration its first role. Refused once it has one, so two Admins answering the
     * same registration can't overwrite each other.
     *
     * @throws ValidationException|AuthorizationException
     */
    public function assign(User $target, string $role, User $by): User
    {
        return $this->locked($target, $role, $by, function (User $user, User $actor) use ($role) {
            if (! $user->needsRole()) {
                throw ValidationException::withMessages(['role' => "{$user->name} already has a role: ".(self::ROLES[$user->role] ?? $user->role).'.']);
            }

            $user->forceFill($role === User::ROLE_ADMIN
                ? ['role' => $role, 'status' => User::STATUS_APPROVED, 'is_active' => true, 'approved_at' => now(), 'approved_by' => $actor->id]
                : $this->awaitingApproval());

            return self::ASSIGNED;
        });
    }

    /** A Delivery Man the existing Approve step must still let in. */
    private function awaitingApproval(): array
    {
        return [
            'role' => User::ROLE_DELIVERY_MAN, 'status' => User::STATUS_PENDING, 'is_active' => false,
            'approved_at' => null, 'approved_by' => null,
        ];
    }

    /**
     * The checks, locks and history shared by both. $apply sets the new values and returns the audit action.
     *
     * @param  callable(User, User, Collection): string  $apply
     */
    private function locked(User $target, string $role, User $by, callable $apply): User
    {
        if (! array_key_exists($role, self::ROLES)) {
            throw ValidationException::withMessages(['role' => 'Choose Admin or Delivery Man.']);
        }

        return DB::transaction(function () use ($target, $by, $apply) {
            [$user, $actor, $locked] = $this->lockAccounts($target, $by, 'You cannot change your own role.');

            $old = $user->only(['role', 'status', 'is_active']);
            $action = $apply($user, $actor, $locked);

            // Signed out everywhere, "remember me" included: the next login opens the right dashboard.
            $user->setRememberToken(Str::random(60));
            $user->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();

            $this->audit->log($action, $user, $old, $user->only(['role', 'status', 'is_active', 'name']), $actor);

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

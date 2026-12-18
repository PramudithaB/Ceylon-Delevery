<?php

namespace App\Services\Riders;

use App\Enums\StockUnitStatus;
use App\Models\RiderAssignment;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Which rider is responsible for which parcel.
 *
 * The current rider is kept on the parcel (stock_units.rider_id, for fast lists); every
 * assignment is also a row in rider_assignments, so reassigning ends the old row and adds
 * a new one: nothing is overwritten. Assignment never changes a parcel's status: the
 * Warehouse scan does that through the ledger and calls assign() in the same transaction.
 */
class RiderAssignmentService
{
    /** A parcel can be reassigned while it is out (Shipping) or waiting to go out again (Rescheduled). */
    public const REASSIGNABLE = [StockUnitStatus::Shipping, StockUnitStatus::Rescheduled];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * The only accounts that may be given parcels: role exactly delivery_man, approved and
     * active. Admins never qualify. Every rider list used for assigning is built from this.
     */
    public static function assignableRiders(): Builder
    {
        return User::query()->where('role', User::ROLE_DELIVERY_MAN)
            ->where('status', User::STATUS_APPROVED)->where('is_active', true);
    }

    public static function isAssignable(?User $rider): bool
    {
        return $rider !== null && $rider->role === User::ROLE_DELIVERY_MAN
            && $rider->status === User::STATUS_APPROVED && (bool) $rider->is_active;
    }

    /**
     * The rider for a submitted rider_id, read fresh from the database. Refuses anything that
     * is not an active, approved delivery man (an Admin's ID included), whatever the form sent.
     *
     * @throws ValidationException on rider_id
     */
    public static function resolveRider(mixed $id): User
    {
        $user = filter_var($id, FILTER_VALIDATE_INT) !== false ? User::find((int) $id) : null;
        if (self::isAssignable($user)) {
            return $user;
        }

        throw ValidationException::withMessages(['rider_id' => match (true) {
            $user === null => 'Choose a rider from the list.',
            $user->role !== User::ROLE_DELIVERY_MAN => 'Only Delivery Men can be given parcels. Admin accounts cannot be assigned as riders.',
            default => "{$user->name} is not an active, approved rider. Choose another rider.",
        }]);
    }

    /**
     * Record $rider as responsible for $unit (call inside the transaction that locked the unit).
     * The rider is checked again against the database, with the row locked, so a role or
     * status change since the page loaded can't slip through.
     *
     * @throws ValidationException
     */
    public function assign(StockUnit $unit, User $rider, User $by, string $source): RiderAssignment
    {
        $fresh = User::whereKey($rider->id)->lockForUpdate()->first();
        if (! self::isAssignable($fresh)) {
            self::resolveRider($rider->id); // throws with the right message
        }
        $now = now();

        RiderAssignment::where('stock_unit_id', $unit->id)->whereNull('ended_at')
            ->update(['ended_at' => $now, 'ended_by' => $by->id, 'end_reason' => 'reassigned', 'updated_at' => $now]);

        $assignment = RiderAssignment::create([
            'stock_unit_id' => $unit->id,
            'rider_id' => $rider->id,
            'assigned_by' => $by->id,
            'assigned_at' => $now,
            'status_at_assignment' => $unit->status->value,
            'source' => $source,
        ]);

        StockUnit::whereKey($unit->id)->update(['rider_id' => $rider->id, 'assigned_at' => $now, 'assigned_by' => $by->id, 'updated_at' => $now]);

        return $assignment;
    }

    /**
     * Give parcels that are out (or rescheduled) to another rider. All or nothing.
     *
     * @param  list<int>  $ids
     * @return int parcels reassigned
     *
     * @throws ValidationException
     */
    public function reassign(array $ids, User $rider, User $by, ?string $note = null): int
    {
        $rider = self::resolveRider($rider->id);

        $ids = array_values(array_unique(array_map('intval', $ids)));

        return DB::transaction(function () use ($ids, $rider, $by, $note) {
            $units = StockUnit::whereIn('id', $ids)->whereNotNull('order_number')->lockForUpdate()->get();
            if ($units->count() !== count($ids)) {
                throw ValidationException::withMessages(['units' => 'Some parcels were not found. Refresh the page and try again.']);
            }

            $problems = [];
            foreach ($units as $unit) {
                if (! in_array($unit->status, self::REASSIGNABLE, true)) {
                    $problems[] = "{$unit->unit_code} is {$unit->status->label()}";
                } elseif ($unit->rider_id === $rider->id) {
                    $problems[] = "{$unit->unit_code} is already with {$rider->name}";
                }
            }
            if ($problems) {
                throw ValidationException::withMessages(['units' => 'Nothing was reassigned: '.implode('; ', $problems).'. Only Shipping or Rescheduled parcels can be reassigned.']);
            }

            foreach ($units as $unit) {
                $previous = $unit->rider_id;
                $assignment = $this->assign($unit, $rider, $by, 'reassign');
                if ($note) {
                    $assignment->update(['notes' => $note]);
                }
                $this->audit->log('parcel.reassigned', $unit, ['rider_id' => $previous], ['rider_id' => $rider->id, 'note' => $note], $by);
            }

            return $units->count();
        });
    }
}

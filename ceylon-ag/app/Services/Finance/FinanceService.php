<?php

namespace App\Services\Finance;

use App\Enums\CollectionMethod;
use App\Enums\CollectionStatus;
use App\Enums\StockUnitStatus;
use App\Models\CodCollection;
use App\Models\RiderAdjustment;
use App\Models\RiderSettlement;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Riders\RiderDay;
use App\Services\SequenceGenerator;
use App\Support\LocalTime;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every write to the money records. Nothing is edited or deleted: a wrong record is voided
 * (or reversed) with a reason, and every change is in the audit log.
 *
 *   COD collections   what the customer paid for a delivered parcel (one active per parcel)
 *   Reviews           an Admin accepts a difference, or charges a shortfall to the rider
 *   Adjustments       audited changes to what a rider owes (charged shortfall, manual, reversal)
 *   Settlements       money a rider hands over to the company
 */
class FinanceService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SequenceGenerator $sequences,
        private readonly FinanceCalculator $calculator,
    ) {}

    /**
     * Record what the customer paid for a delivered parcel. Cash and Other are held by the
     * rider; LankaQR, bank and card wait for an Admin to verify the payment arrived.
     * A difference from the COD is flagged for review. Call inside the delivery's transaction
     * (it opens its own when there is none).
     */
    public function recordCollection(StockUnit $unit, string $amount, CollectionMethod $method, User $by, ?string $reference = null, ?string $remarks = null, ?string $key = null): CodCollection
    {
        return DB::transaction(function () use ($unit, $amount, $method, $by, $reference, $remarks, $key) {
            if ($key && ($existing = CodCollection::where('idempotency_key', $key)->first())) {
                return $existing; // the same form sent twice
            }

            $unit = StockUnit::whereKey($unit->id)->lockForUpdate()->firstOrFail();
            if (! $unit->isOrder() || $unit->status !== StockUnitStatus::Delivered) {
                throw ValidationException::withMessages(['amount' => "{$unit->unit_code} is not Delivered, so no COD can be collected for it."]);
            }
            if (CodCollection::where('active_key', $unit->id)->exists()) {
                throw ValidationException::withMessages(['amount' => "A collection is already recorded for {$unit->unit_code}. Void it first to record a different one."]);
            }

            $collected = Money::toCents($amount);
            if ($collected < 0) {
                throw ValidationException::withMessages(['amount' => 'The amount cannot be negative.']);
            }
            $reference = trim((string) $reference) ?: null;
            if ($method->needsVerification() && $collected > 0 && ! $reference) {
                throw ValidationException::withMessages(['payment_reference' => "Enter the {$method->label()} reference so the payment can be checked."]);
            }

            $expected = Money::toCents($unit->cod_amount);
            $difference = $collected - $expected;

            $collection = CodCollection::create([
                'stock_unit_id' => $unit->id,
                'rider_id' => $unit->rider_id,
                'expected_amount' => Money::fromCents($expected),
                'collected_amount' => Money::fromCents($collected),
                'difference' => Money::fromCents($difference),
                'payment_method' => $method,
                'payment_reference' => $reference,
                'status' => $method->needsVerification() && $collected > 0 ? CollectionStatus::PendingVerification : CollectionStatus::Collected,
                'active_key' => $unit->id,
                'review_status' => $difference !== 0 ? 'pending' : null,
                'recorded_by' => $by->id,
                'collected_at' => now(),
                'remarks' => trim((string) $remarks) ?: null,
                'idempotency_key' => $key,
            ]);

            $this->audit->log('cod.collected', $collection, [], [
                'parcel' => $unit->unit_code, 'expected' => $collection->expected_amount, 'collected' => $collection->collected_amount,
                'method' => $method->value, 'status' => $collection->status->value,
            ], $by);

            return $collection;
        });
    }

    /** An Admin confirms a LankaQR / bank / card payment arrived in the company's account. */
    public function verify(CodCollection $collection, User $admin, ?string $note = null): CodCollection
    {
        return $this->changeCollection($collection, $admin, CollectionStatus::PendingVerification, function (CodCollection $c) use ($admin, $note) {
            $c->forceFill(['status' => CollectionStatus::Verified, 'verified_by' => $admin->id, 'verified_at' => now(), 'verification_note' => $note])->save();
            $this->audit->log('cod.verified', $c, ['status' => 'pending_verification'], ['status' => 'verified', 'note' => $note], $admin);
        });
    }

    /** The payment was not found: it is not collected, and a correct one can be recorded. */
    public function reject(CodCollection $collection, User $admin, string $note): CodCollection
    {
        return $this->changeCollection($collection, $admin, CollectionStatus::PendingVerification, function (CodCollection $c) use ($admin, $note) {
            $c->forceFill(['status' => CollectionStatus::Rejected, 'active_key' => null, 'verified_by' => $admin->id, 'verified_at' => now(), 'verification_note' => $note])->save();
            $this->audit->log('cod.rejected', $c, ['status' => 'pending_verification'], ['status' => 'rejected', 'note' => $note], $admin);
        });
    }

    /** Cancel a collection recorded by mistake. A shortfall charged for it is reversed. */
    public function void(CodCollection $collection, User $admin, string $reason): CodCollection
    {
        return $this->changeCollection($collection, $admin, null, function (CodCollection $c) use ($admin, $reason) {
            if (! in_array($c->status, [CollectionStatus::Collected, CollectionStatus::PendingVerification, CollectionStatus::Verified], true)) {
                throw ValidationException::withMessages(['reason' => 'This collection is already '.strtolower($c->status->label()).'.']);
            }
            $old = $c->status->value;
            $c->forceFill(['status' => CollectionStatus::Voided, 'active_key' => null, 'voided_by' => $admin->id, 'voided_at' => now(), 'void_reason' => $reason])->save();

            RiderAdjustment::where('cod_collection_id', $c->id)->where('type', RiderAdjustment::SHORTFALL)->whereDoesntHave('reversal')->get()
                ->each(fn (RiderAdjustment $a) => $this->writeReversal($a, $admin, "Collection voided: {$reason}"));

            $this->audit->log('cod.voided', $c, ['status' => $old], ['status' => 'voided', 'reason' => $reason], $admin);
        });
    }

    /**
     * Decide on a collection that differs from the COD. Approve: the difference is accepted.
     * Reject a shortfall: the missing amount is charged to the rider (an adjustment).
     */
    public function review(CodCollection $collection, User $admin, bool $approve, ?string $note = null): CodCollection
    {
        return $this->changeCollection($collection, $admin, null, function (CodCollection $c) use ($admin, $approve, $note) {
            if ($c->review_status !== 'pending' || $c->active_key === null) {
                throw ValidationException::withMessages(['decision' => 'This difference has already been reviewed.']);
            }
            if (! $approve && ! $note) {
                throw ValidationException::withMessages(['note' => 'Give a reason for charging the difference.']);
            }
            $c->forceFill(['review_status' => $approve ? 'approved' : 'rejected', 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'review_note' => $note])->save();

            $short = -Money::toCents($c->difference);
            if (! $approve && $short > 0 && $c->rider_id) {
                $adjustment = RiderAdjustment::create([
                    'rider_id' => $c->rider_id, 'stock_unit_id' => $c->stock_unit_id, 'cod_collection_id' => $c->id,
                    'amount' => Money::fromCents($short), 'type' => RiderAdjustment::SHORTFALL,
                    'reason' => $note, 'created_by' => $admin->id,
                ]);
                $this->audit->log('rider.adjustment', $adjustment, [], ['amount' => $adjustment->amount, 'type' => $adjustment->type], $admin);
            }
            $this->audit->log('cod.reviewed', $c, ['review_status' => 'pending'], ['review_status' => $c->review_status, 'note' => $note], $admin);
        });
    }

    /** A manual change to what a rider owes (positive: owes more). */
    public function adjust(User $rider, string $amount, string $reason, User $admin): RiderAdjustment
    {
        $cents = Money::toCents($amount);
        if ($cents === 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount other than zero.']);
        }

        return DB::transaction(function () use ($rider, $cents, $reason, $admin) {
            $a = RiderAdjustment::create(['rider_id' => $rider->id, 'amount' => Money::fromCents($cents), 'type' => RiderAdjustment::MANUAL, 'reason' => $reason, 'created_by' => $admin->id]);
            $this->audit->log('rider.adjustment', $a, [], ['amount' => $a->amount, 'type' => $a->type, 'reason' => $reason], $admin);

            return $a;
        });
    }

    /** Undo an adjustment with an opposite one. The original stays. */
    public function reverse(RiderAdjustment $adjustment, User $admin, string $reason): RiderAdjustment
    {
        return DB::transaction(function () use ($adjustment, $admin, $reason) {
            $adjustment = RiderAdjustment::whereKey($adjustment->id)->lockForUpdate()->firstOrFail();
            if ($adjustment->type === RiderAdjustment::REVERSAL || $adjustment->reversal()->exists()) {
                throw ValidationException::withMessages(['reason' => 'This adjustment has already been reversed, or is itself a reversal.']);
            }

            return $this->writeReversal($adjustment, $admin, $reason);
        });
    }

    /**
     * A handover: money an Admin physically received from a rider. Each one is its own
     * transaction; earlier ones are never changed. The amount is what the Admin counted,
     * never assumed: a partial payment is normal and leaves the rest outstanding. It can never
     * be more than the rider owes (overall, and for $forDate when it is for one delivery day);
     * corrections go through adjustments. The same form sent twice (same key) records it once,
     * and a payment reference already used for this rider is refused.
     */
    public function settle(User $rider, string $amount, CollectionMethod $method, User $admin, ?string $reference = null, ?string $remarks = null, ?string $key = null, ?\DateTimeInterface $receivedAt = null, ?string $forDate = null): RiderSettlement
    {
        return DB::transaction(function () use ($rider, $amount, $method, $admin, $reference, $remarks, $key, $receivedAt, $forDate) {
            if ($key && ($existing = RiderSettlement::where('idempotency_key', $key)->first())) {
                return $existing;
            }
            if (! $admin->isAdmin()) {
                throw new AuthorizationException('Only an Admin can record money received from a rider.');
            }
            if (! $rider->isDeliveryMan()) {
                throw ValidationException::withMessages(['rider_id' => 'Handovers can only be recorded for riders (Delivery Men).']);
            }
            // One handover per rider at a time, so two Admins can't both take the same balance.
            User::whereKey($rider->id)->lockForUpdate()->firstOrFail();

            $cents = Money::toCents($amount);
            $balance = $this->calculator->riderBalance($rider->id);
            $reference = trim((string) $reference) ?: null;
            $receivedAt = $receivedAt ? CarbonImmutable::instance($receivedAt) : now();

            if ($cents <= 0) {
                throw ValidationException::withMessages(['amount' => 'Enter the amount received.']);
            }
            if ($receivedAt->isAfter(now()->addMinute())) {
                throw ValidationException::withMessages(['received_at' => 'The handover date cannot be in the future.']);
            }
            if ($reference && RiderSettlement::received()->where('rider_id', $rider->id)->where('payment_reference', $reference)->exists()) {
                throw ValidationException::withMessages(['payment_reference' => "Reference {$reference} is already recorded for {$rider->name}. This looks like a duplicate."]);
            }
            if ($forDate !== null) {
                $dayDue = Money::toCents(app(RiderDay::class)->summary($rider, $forDate)['due']);
                if ($cents > $dayDue) {
                    throw ValidationException::withMessages(['amount' => 'Only '.Money::format(Money::fromCents($dayDue))." is still due from {$rider->name} for ".CarbonImmutable::parse($forDate)->format('d M Y').'. A handover cannot be more than the amount due.']);
                }
            }
            if ($cents > $balance) {
                throw ValidationException::withMessages(['amount' => "{$rider->name} owes ".Money::format(Money::fromCents(max(0, $balance))).' in total. A handover cannot be more than the amount due; use an adjustment for corrections.']);
            }

            $settlement = RiderSettlement::create([
                'reference' => 'SET-'.LocalTime::dayCode().'-'.str_pad((string) $this->sequences->next('rider_settlement'), 4, '0', STR_PAD_LEFT),
                'rider_id' => $rider->id,
                'for_date' => $forDate,
                'amount' => Money::fromCents($cents),
                'payment_method' => $method,
                'payment_reference' => trim((string) $reference) ?: null,
                'remarks' => trim((string) $remarks) ?: null,
                'balance_before' => Money::fromCents($balance),
                'balance_after' => Money::fromCents($balance - $cents),
                'status' => RiderSettlement::RECEIVED,
                'received_by' => $admin->id,
                'received_at' => $receivedAt,
                'idempotency_key' => $key,
            ]);
            $this->audit->log('rider.handover', $settlement, [], [
                'reference' => $settlement->reference, 'rider' => $rider->name, 'amount' => $settlement->amount,
                'owed_before' => $settlement->balance_before, 'owed_after' => $settlement->balance_after, 'received_at' => $receivedAt->toIso8601String(), 'for_date' => $forDate,
            ], $admin);

            return $settlement;
        });
    }

    /**
     * Cancel a handover recorded by mistake. The row stays (marked cancelled, with who, when
     * and why) and stops counting, so the rider owes that amount again.
     */
    public function voidSettlement(RiderSettlement $settlement, User $admin, string $reason): RiderSettlement
    {
        if (! $admin->isAdmin()) {
            throw new AuthorizationException('Only an Admin can cancel a handover.');
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Give a reason for cancelling.']);
        }

        return DB::transaction(function () use ($settlement, $admin, $reason) {
            $settlement = RiderSettlement::whereKey($settlement->id)->lockForUpdate()->firstOrFail();
            if ($settlement->isVoided()) {
                throw ValidationException::withMessages(['reason' => 'This handover is already cancelled.']);
            }
            $settlement->forceFill(['status' => RiderSettlement::VOIDED, 'voided_by' => $admin->id, 'voided_at' => now(), 'void_reason' => $reason])->save();
            $this->audit->log('rider.handover_cancelled', $settlement, ['status' => 'received'], [
                'status' => 'cancelled', 'reason' => $reason, 'amount' => $settlement->amount,
                'rider_owes_now' => Money::fromCents($this->calculator->riderBalance($settlement->rider_id)),
            ], $admin);

            return $settlement;
        });
    }

    private function writeReversal(RiderAdjustment $a, User $admin, string $reason): RiderAdjustment
    {
        $r = RiderAdjustment::create([
            'rider_id' => $a->rider_id, 'stock_unit_id' => $a->stock_unit_id, 'cod_collection_id' => $a->cod_collection_id,
            'amount' => Money::fromCents(-Money::toCents($a->amount)), 'type' => RiderAdjustment::REVERSAL,
            'reason' => $reason, 'reverses_id' => $a->id, 'created_by' => $admin->id,
        ]);
        $this->audit->log('rider.adjustment_reversed', $r, [], ['reverses' => $a->id, 'amount' => $r->amount, 'reason' => $reason], $admin);

        return $r;
    }

    /** Lock the collection, check its status, then apply $change. */
    private function changeCollection(CodCollection $collection, User $admin, ?CollectionStatus $mustBe, callable $change): CodCollection
    {
        return DB::transaction(function () use ($collection, $mustBe, $change) {
            $c = CodCollection::whereKey($collection->id)->lockForUpdate()->firstOrFail();
            if ($mustBe && $c->status !== $mustBe) {
                throw ValidationException::withMessages(['status' => 'This collection is '.strtolower($c->status->label()).' now. Reload the page.']);
            }
            $change($c);

            return $c->refresh();
        });
    }
}

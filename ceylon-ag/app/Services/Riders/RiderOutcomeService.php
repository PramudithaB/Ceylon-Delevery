<?php

namespace App\Services\Riders;

use App\Enums\CollectionMethod;
use App\Enums\StockUnitStatus;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Finance\FinanceService;
use App\Services\Stock\StockLedger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What a rider records for a parcel they are delivering: Delivered (with the COD they took),
 * Returned or Rescheduled. Only their own parcel, only while it is out (Shipping).
 * The row is locked, so a double tap records it once: the second is reported, not repeated.
 */
class RiderOutcomeService
{
    private const OUTCOMES = [
        'delivered' => [StockUnitStatus::Delivered, 'delivered_at', 'delivered_by', 'Delivered'],
        'returned' => [StockUnitStatus::Returned, 'returned_at', 'returned_by', 'Returned'],
        'rescheduled' => [StockUnitStatus::Rescheduled, 'rescheduled_at', 'rescheduled_by', 'Rescheduled'],
    ];

    public function __construct(
        private readonly StockLedger $ledger,
        private readonly FinanceService $finance,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{amount?: ?string, method?: ?CollectionMethod, reference?: ?string, remark?: ?string, key?: ?string}  $data
     * @return array{changed: bool, message: string}
     */
    public function record(StockUnit $unit, string $outcome, User $rider, array $data = []): array
    {
        [$to, $atColumn, $byColumn, $label] = self::OUTCOMES[$outcome] ?? throw new \InvalidArgumentException("Unknown outcome {$outcome}.");

        return DB::transaction(function () use ($unit, $outcome, $to, $atColumn, $byColumn, $label, $rider, $data) {
            $unit = StockUnit::whereKey($unit->id)->lockForUpdate()->firstOrFail();

            if ((int) $unit->rider_id !== $rider->id || ! $unit->isOrder()) {
                throw new AuthorizationException('This parcel is not assigned to you.');
            }
            if ($unit->status === $to && (int) $unit->{$byColumn} === $rider->id) {
                return ['changed' => false, 'message' => "{$unit->unit_code} is already marked {$label}. Nothing changed."];
            }
            if ($unit->status !== StockUnitStatus::Shipping) {
                throw ValidationException::withMessages(['status' => "{$unit->unit_code} is {$unit->status->label()} now, so it can't be marked {$label}. Ask the office if this is wrong."]);
            }

            $remark = trim((string) ($data['remark'] ?? '')) ?: null;
            $this->ledger->transition([$unit->id], $to, $rider, [
                'source' => 'rider',
                'notes' => "Marked {$label} by rider {$rider->name}".($remark ? ": {$remark}" : ''),
                'set' => [$atColumn => now(), $byColumn => $rider->id, 'outcome_remark' => $remark],
            ]);

            $unit->refresh();
            $message = "{$unit->unit_code} marked {$label}.";

            if ($outcome === 'delivered') {
                $amount = (string) ($data['amount'] ?? '0');
                if (bccomp($unit->cod_amount ?? '0', '0', 2) > 0 || bccomp($amount, '0', 2) > 0) {
                    $collection = $this->finance->recordCollection(
                        $unit, $amount, $data['method'] ?? CollectionMethod::Cash, $rider,
                        $data['reference'] ?? null, $remark, $data['key'] ?? null,
                    );
                    $message .= $collection->status->counts()
                        ? ' COD recorded: Rs '.number_format((float) $collection->collected_amount, 2).'.'
                        : " {$collection->payment_method->label()} payment recorded: the office will verify it.";
                    if ($collection->review_status === 'pending') {
                        $message .= ' The amount differs from the COD, so the office will review it.';
                    }
                }
            }

            $this->audit->log("rider.parcel_{$outcome}", $unit, ['status' => 'shipping'], ['status' => $to->value, 'remark' => $remark], $rider);

            return ['changed' => true, 'message' => $message];
        });
    }
}

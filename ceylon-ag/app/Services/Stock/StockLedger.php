<?php

namespace App\Services\Stock;

use App\Enums\StockUnitStatus;
use App\Exceptions\InvalidStockTransition;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The only way item statuses change. Every change writes a stock_movements (history) row
 * in the same transaction, works on any number of units in chunks, and is
 * all-or-nothing: if one unit is in the wrong state, none move.
 */
class StockLedger
{
    private const CHUNK = 500;

    /**
     * @param  iterable<int>  $unitIds
     * @param  array{source?:string, reference?:?Model, notes?:?string, set?:array<string,mixed>}  $context
     *                                                                                                       `set` = extra columns to update (e.g. printed_at, parcel_id)
     * @return int units moved
     *
     * @throws InvalidStockTransition
     */
    public function transition(iterable $unitIds, StockUnitStatus $to, ?User $by, array $context = []): int
    {
        $ids = array_values(array_unique(array_map('intval', is_array($unitIds) ? $unitIds : iterator_to_array($unitIds))));

        if ($ids === []) {
            return 0;
        }

        return DB::transaction(function () use ($ids, $to, $by, $context): int {
            $allowedFrom = array_map(fn ($s) => $s->value, StockUnitStatus::allowedSourcesFor($to));
            $now = now();

            // Lock and check every unit before changing any.
            $current = [];
            foreach (array_chunk($ids, self::CHUNK) as $chunk) {
                foreach (StockUnit::whereIn('id', $chunk)->lockForUpdate()->get(['id', 'unit_code', 'status']) as $unit) {
                    $current[$unit->id] = $unit;
                }
            }

            $missing = array_diff($ids, array_keys($current));
            $blocked = array_filter($current, fn ($u) => ! in_array($u->status->value, $allowedFrom, true));

            if ($missing || $blocked) {
                throw InvalidStockTransition::for(
                    [...array_map(fn ($u) => $u->unit_code.' ('.$u->status->label().')', array_values($blocked)), ...array_map(fn ($id) => "#{$id} (not found)", $missing)],
                    $to
                );
            }

            $reference = $context['reference'] ?? null;

            foreach (array_chunk($ids, self::CHUNK) as $chunk) {
                StockUnit::whereIn('id', $chunk)->update([
                    ...($context['set'] ?? []),
                    'status' => $to->value,
                    'updated_at' => $now,
                ]);

                DB::table('stock_movements')->insert(array_map(fn ($id) => [
                    'stock_unit_id' => $id,
                    'from_status' => $current[$id]->status->value,
                    'to_status' => $to->value,
                    'user_id' => $by?->id,
                    'source' => $context['source'] ?? 'web',
                    'reference_type' => $reference?->getMorphClass(),
                    'reference_id' => $reference?->getKey(),
                    'notes' => $context['notes'] ?? null,
                    'created_at' => $now,
                ], $chunk));
            }

            return count($ids);
        });
    }

    /** Record the first movement (nothing → saved_pending_print) for newly created units. */
    public function recordCreated(array $unitIds, ?User $by, string $source = 'web', ?Model $reference = null): void
    {
        $now = now();

        foreach (array_chunk($unitIds, self::CHUNK) as $chunk) {
            DB::table('stock_movements')->insert(array_map(fn ($id) => [
                'stock_unit_id' => $id,
                'from_status' => null,
                'to_status' => StockUnitStatus::SavedPendingPrint->value,
                'user_id' => $by?->id,
                'source' => $source,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'notes' => 'Item registered',
                'created_at' => $now,
            ], $chunk));
        }
    }
}

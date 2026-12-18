<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Hands out gap-free numbers per named sequence. The counter row is locked for
 * the duration of the transaction, so two requests can never get the same number.
 */
class SequenceGenerator
{
    public function next(string $name): int
    {
        return $this->reserve($name, 1);
    }

    /**
     * Reserve $count consecutive numbers in one locked step and return the first.
     * Used to number thousands of stock units without thousands of round trips.
     */
    public function reserve(string $name, int $count): int
    {
        if ($count < 1) {
            throw new \InvalidArgumentException('Count must be at least 1.');
        }

        return DB::transaction(function () use ($name, $count): int {
            DB::table('sequences')->insertOrIgnore([
                'name' => $name,
                'value' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $current = (int) DB::table('sequences')->where('name', $name)->lockForUpdate()->value('value');
            DB::table('sequences')->where('name', $name)->update([
                'value' => $current + $count,
                'updated_at' => now(),
            ]);

            return $current + 1;
        });
    }

    /** Current value (0 if the sequence has never been used). */
    public function current(string $name): int
    {
        return (int) DB::table('sequences')->where('name', $name)->value('value');
    }

    /**
     * Move a sequence forward to at least $value (never backwards). Used to recover
     * when a counter is behind the data, e.g. after restoring an older backup.
     */
    public function ensureAtLeast(string $name, int $value): void
    {
        DB::transaction(function () use ($name, $value): void {
            DB::table('sequences')->insertOrIgnore(['name' => $name, 'value' => 0, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('sequences')->where('name', $name)->where('value', '<', $value)->update(['value' => $value, 'updated_at' => now()]);
        });
    }
}

<?php

namespace Tests\Concerns;

use App\Models\StockImportBatch;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\Orders\OrderEntryService;
use App\Services\Orders\ShippingService;
use App\Services\Stock\StockPrintService;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Orders saved through Bulk Order Entry, and (optionally) their labels printed and confirmed. */
trait MakesOrders
{
    private int $orderSeq = 0;

    private ?User $testRider = null;

    /** An approved, active rider (Delivery Man) to send parcels out with. */
    protected function rider(): User
    {
        return $this->testRider ??= User::factory()->create(['name' => 'Ravi Rider']);
    }

    /** One pasted row: OrderFields key => value. */
    protected function orderRow(array $overrides = []): array
    {
        $n = ++$this->orderSeq;

        return [
            'order_number' => "ORD-{$n}", 'customer_name' => "Customer {$n}", 'address' => "No {$n}, Temple Road, Nugegoda",
            'description' => 'PESTO 200 ml × 2', 'phone' => '0771234567', 'phone_2' => '', 'cod_amount' => '1500',
            'city' => 'Nugegoda', 'remarks' => '', ...$overrides,
        ];
    }

    /**
     * Save $rows (or $rows new orders) on Bulk Order Entry; with $confirm, print and
     * confirm the labels so they are In Warehouse.
     *
     * @param  int|list<array<string, string>>  $rows
     */
    protected function enterOrders(int|array $rows, User $admin, bool $confirm = true): StockImportBatch
    {
        $rows = is_int($rows) ? array_map(fn () => $this->orderRow(), range(1, $rows)) : $rows;
        [$batch, $job] = app(OrderEntryService::class)->save($rows, (string) Str::uuid(), $admin);

        if ($confirm) {
            app(StockPrintService::class)->confirm($job, $admin, $job->units_count);
        }

        return $batch->fresh();
    }

    /**
     * Orders entered, printed and scanned out to $rider (In Warehouse → Shipping).
     *
     * @param  int|list<array<string, string>>  $rows
     * @return Collection<int, StockUnit>
     */
    protected function shipOrders(int|array $rows, User $admin, ?User $rider = null): Collection
    {
        $batch = $this->enterOrders($rows, $admin);
        $units = StockUnit::where('stock_import_batch_id', $batch->id)->orderBy('id')->get();
        foreach ($units as $unit) {
            app(ShippingService::class)->ship($unit->barcode, $admin, $rider ?? $this->rider());
        }

        return $units->map->fresh();
    }
}

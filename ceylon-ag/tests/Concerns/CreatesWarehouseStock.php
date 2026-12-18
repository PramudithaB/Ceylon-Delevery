<?php

namespace Tests\Concerns;

use App\Enums\ImportBatchStatus;
use App\Enums\ImportSource;
use App\Models\Product;
use App\Models\StockImportBatch;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\Stock\StockCodeGenerator;

/** Register items straight into the warehouse (labels already confirmed) for tests. */
trait CreatesWarehouseStock
{
    protected function stockUp(Product $product, int $count, string $status = 'in_warehouse'): void
    {
        $batch = StockImportBatch::create([
            'batch_code' => app(StockCodeGenerator::class)->batchCode(),
            'source' => ImportSource::Manual,
            'status' => ImportBatchStatus::Printed,
            'created_by' => User::query()->value('id') ?? User::factory()->admin()->create()->id,
        ]);

        $rows = [];
        foreach (app(StockCodeGenerator::class)->unitIdentifiers($count) as $codes) {
            $rows[] = [...$codes, 'product_id' => $product->id, 'stock_import_batch_id' => $batch->id,
                'received_date' => now()->toDateString(), 'status' => $status, 'printed_at' => now(), 'print_count' => 1,
                'created_at' => now(), 'updated_at' => now()];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            StockUnit::insert($chunk);
        }
    }
}

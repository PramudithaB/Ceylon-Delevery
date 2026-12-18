<?php

namespace App\Jobs;

use App\Models\StockImportBatch;
use App\Models\User;
use App\Services\Stock\StockBatchSaver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Saves a large stock batch in the background. Each chunk is its own transaction and
 * finished rows are marked Imported, so a retry continues where the last try stopped.
 */
class SaveStockBatch implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 900;

    public function __construct(public readonly int $batchId, public readonly ?int $userId) {}

    public function uniqueId(): string
    {
        return (string) $this->batchId;
    }

    public function backoff(): array
    {
        return [10, 60];
    }

    public function handle(StockBatchSaver $saver): void
    {
        $batch = StockImportBatch::find($this->batchId);

        if ($batch) {
            $saver->process($batch, $this->user());
        }
    }

    public function failed(?Throwable $e): void
    {
        if ($batch = StockImportBatch::find($this->batchId)) {
            app(StockBatchSaver::class)->fail($batch, $this->user(), $e?->getMessage() ?? 'Unknown error');
        }
    }

    private function user(): ?User
    {
        return $this->userId ? User::find($this->userId) : null;
    }
}

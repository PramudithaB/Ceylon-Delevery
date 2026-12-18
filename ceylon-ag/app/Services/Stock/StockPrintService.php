<?php

namespace App\Services\Stock;

use App\Enums\ImportBatchStatus;
use App\Enums\PrintJobStatus;
use App\Enums\StockUnitStatus;
use App\Models\StockImportBatch;
use App\Models\StockPrintJob;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mandatory label printing.
 *
 *   open     pending/failed units → Printing, one print job (= print history row)
 *   confirm  Printing → Printed (→ In Warehouse when receive_on_print_confirm)
 *   fail     Printing → Print Failed (print again later)
 *   cancel   Printing → Pending Print
 *   reprint  replacement labels for already printed units: logged, no status change
 *
 * Opening the label sheet never counts as printed: only "Confirm print completed" does.
 */
class StockPrintService
{
    public function __construct(
        private readonly StockLedger $ledger,
        private readonly StockCodeGenerator $codes,
        private readonly AuditLogger $audit,
    ) {}

    /** Next labels of a batch that still need printing (at most max_labels_per_job). */
    public function open(StockImportBatch $batch, User $by, string $size): StockPrintJob
    {
        $this->guardSize($size);

        return DB::transaction(function () use ($batch, $by, $size) {
            $locked = StockImportBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [ImportBatchStatus::PendingPrint, ImportBatchStatus::Printing, ImportBatchStatus::PrintFailed], true)) {
                throw ValidationException::withMessages(['print' => "{$locked->batch_code} has no labels waiting to be printed."]);
            }

            if ($open = $locked->printJobs()->where('status', PrintJobStatus::Printing->value)->first()) {
                throw ValidationException::withMessages(['print' => "{$open->job_code} is still open. Confirm, mark as failed or cancel it first."]);
            }

            $ids = $locked->units()
                ->whereIn('status', [StockUnitStatus::SavedPendingPrint->value, StockUnitStatus::PrintFailed->value])
                ->orderBy('id')
                ->limit(config('stock.max_labels_per_job'))
                ->pluck('id');

            if ($ids->isEmpty()) {
                throw ValidationException::withMessages(['print' => 'No labels are waiting to be printed.']);
            }

            $job = $this->createJob($locked, $by, $size, 'initial', $ids->all());
            $this->ledger->transition($ids, StockUnitStatus::Printing, $by, ['reference' => $job, 'notes' => "Label sheet {$job->job_code} opened"]);
            $locked->update(['status' => ImportBatchStatus::Printing]);

            return $job;
        });
    }

    /** Replacement labels for units that were already printed (damaged or lost sticker). */
    public function reprint(StockImportBatch $batch, array $unitIds, User $by, string $size, string $reason): StockPrintJob
    {
        $this->guardSize($size);

        return DB::transaction(function () use ($batch, $unitIds, $by, $size, $reason) {
            $ids = $batch->units()->whereIn('id', $unitIds)->whereNotNull('printed_at')
                ->whereNotIn('status', [StockUnitStatus::Cancelled->value, StockUnitStatus::Printing->value])
                ->orderBy('id')->pluck('id');

            if ($ids->isEmpty()) {
                throw ValidationException::withMessages(['print' => 'Only labels that were already printed can be reprinted.']);
            }
            if ($ids->count() > config('stock.max_labels_per_job')) {
                throw ValidationException::withMessages(['print' => 'Reprint at most '.config('stock.max_labels_per_job').' labels at a time.']);
            }

            $job = $this->createJob($batch, $by, $size, 'reprint', $ids->all(), $reason);
            $this->audit->log('stock_print.reprint_opened', $job, new: ['job' => $job->job_code, 'units' => $ids->count(), 'reason' => $reason], user: $by);

            return $job;
        });
    }

    /** "CONFIRM PRINT COMPLETED": who, when and how many labels. */
    public function confirm(StockPrintJob $job, User $by, int $labelsPrinted): StockPrintJob
    {
        return DB::transaction(function () use ($job, $by, $labelsPrinted) {
            $job = $this->lockOpen($job);

            if ($labelsPrinted !== $job->units_count) {
                throw ValidationException::withMessages(['labels_printed' => "This sheet has {$job->units_count} labels. If fewer printed correctly, choose \"Print failed\" and print again."]);
            }

            $ids = $job->units()->pluck('stock_units.id');
            $now = now();

            if ($job->type === 'reprint') {
                StockUnit::whereIn('id', $ids)->update(['print_count' => DB::raw('print_count + 1'), 'updated_at' => $now]);
            } else {
                $this->ledger->transition($ids, StockUnitStatus::PrintedConfirmed, $by, [
                    'reference' => $job, 'notes' => "Print confirmed ({$job->job_code})",
                    'set' => ['printed_at' => $now, 'print_confirmed_by' => $by->id, 'print_count' => DB::raw('print_count + 1')],
                ]);

                if (config('stock.receive_on_print_confirm')) {
                    $this->ledger->transition($ids, StockUnitStatus::InWarehouse, $by, [
                        'reference' => $job, 'notes' => 'Received into warehouse on print confirmation',
                    ]);
                }
            }

            $job->update([
                'status' => PrintJobStatus::Confirmed, 'confirmed_by' => $by->id, 'confirmed_at' => $now, 'labels_confirmed' => $labelsPrinted,
            ]);
            $this->audit->log('stock_print.confirmed', $job, new: ['job' => $job->job_code, 'type' => $job->type, 'labels' => $labelsPrinted], user: $by);

            if ($job->type === 'initial') {
                $this->refreshBatch($job->batch, $by);
            }

            return $job;
        });
    }

    public function fail(StockPrintJob $job, User $by, ?string $reason): StockPrintJob
    {
        return $this->close($job, $by, PrintJobStatus::Failed, StockUnitStatus::PrintFailed, $reason ?: 'Print failed');
    }

    public function cancel(StockPrintJob $job, User $by): StockPrintJob
    {
        return $this->close($job, $by, PrintJobStatus::Cancelled, StockUnitStatus::SavedPendingPrint, 'Print cancelled');
    }

    // Internals

    private function close(StockPrintJob $job, User $by, PrintJobStatus $jobStatus, StockUnitStatus $unitStatus, string $note): StockPrintJob
    {
        return DB::transaction(function () use ($job, $by, $jobStatus, $unitStatus, $note) {
            $job = $this->lockOpen($job);

            if ($job->type === 'initial') {
                $this->ledger->transition($job->units()->pluck('stock_units.id'), $unitStatus, $by, ['reference' => $job, 'notes' => "{$note} ({$job->job_code})"]);
            }

            $job->update(['status' => $jobStatus, 'confirmed_by' => $by->id, 'confirmed_at' => now(), 'notes' => mb_substr($note, 0, 1000)]);
            $this->audit->log('stock_print.'.$jobStatus->value, $job, new: ['job' => $job->job_code, 'note' => $note], user: $by);

            if ($job->type === 'initial') {
                $this->refreshBatch($job->batch, $by);
            }

            return $job;
        });
    }

    private function createJob(StockImportBatch $batch, User $by, string $size, string $type, array $ids, ?string $notes = null): StockPrintJob
    {
        $job = StockPrintJob::create([
            'job_code' => $this->codes->printJobCode(),
            'stock_import_batch_id' => $batch->id,
            'type' => $type,
            'scope' => count($ids) === $batch->units_created ? 'batch' : 'selected',
            'label_size' => $size,
            'units_count' => count($ids),
            'status' => PrintJobStatus::Printing,
            'opened_by' => $by->id,
            'opened_at' => now(),
            'notes' => $notes,
        ]);

        foreach (array_chunk($ids, 500) as $chunk) {
            DB::table('stock_print_job_units')->insert(array_map(fn ($id) => ['stock_print_job_id' => $job->id, 'stock_unit_id' => $id], $chunk));
        }

        return $job;
    }

    private function lockOpen(StockPrintJob $job): StockPrintJob
    {
        $locked = StockPrintJob::whereKey($job->id)->lockForUpdate()->firstOrFail();

        if ($locked->status !== PrintJobStatus::Printing) {
            throw ValidationException::withMessages(['print' => "{$locked->job_code} is already {$locked->status->label()}."]);
        }

        return $locked;
    }

    /** Batch status follows its units: done when nothing is left to print. */
    /** Recalculate a saved batch's status from its items (deleted items no longer count). */
    public function refreshBatch(StockImportBatch $batch, User $by): void
    {
        $batch = StockImportBatch::whereKey($batch->id)->lockForUpdate()->first();
        $counts = $batch->units()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        if ($counts->sum() === 0) { // every item was deleted before printing
            $batch->update(['status' => ImportBatchStatus::Cancelled]);
            $this->audit->log('stock_import.cancelled', $batch, new: ['batch_code' => $batch->batch_code, 'reason' => 'All items deleted before printing'], user: $by);

            return;
        }

        $status = match (true) {
            ($counts[StockUnitStatus::Printing->value] ?? 0) > 0 => ImportBatchStatus::Printing,
            ($counts[StockUnitStatus::PrintFailed->value] ?? 0) > 0 => ImportBatchStatus::PrintFailed,
            ($counts[StockUnitStatus::SavedPendingPrint->value] ?? 0) > 0 => ImportBatchStatus::PendingPrint,
            default => ImportBatchStatus::Printed,
        };

        $batch->update([
            'status' => $status,
            'printed_at' => $status === ImportBatchStatus::Printed ? now() : null,
            'printed_by' => $status === ImportBatchStatus::Printed ? $by->id : null,
        ]);

        if ($status === ImportBatchStatus::Printed) {
            $this->audit->log('stock_import.printed', $batch, new: ['batch_code' => $batch->batch_code, 'units' => $batch->units_created], user: $by);
        }
    }

    private function guardSize(string $size): void
    {
        if (! array_key_exists($size, config('stock.label_sizes'))) {
            throw ValidationException::withMessages(['label_size' => 'Choose a label size.']);
        }
    }
}

<?php

namespace Tests\Feature;

use App\Enums\ImportBatchStatus;
use App\Enums\PrintJobStatus;
use App\Models\AuditLog;
use App\Models\Product;
use App\Models\StockImportBatch;
use App\Models\StockMovement;
use App\Models\StockPrintJob;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\Stock\Import\StockImportService;
use App\Services\Stock\StockBatchSaver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\MakesItemRows;
use Tests\TestCase;

class StockPrintingTest extends TestCase
{
    use MakesItemRows, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-14 09:00:00');
        $this->admin = User::factory()->admin()->create();
        Product::factory()->create(['name' => 'PESTO', 'sku' => 'CAM-01', 'size' => '200 ml']);
    }

    private function savedBatch(int $qty = 10): StockImportBatch
    {
        $batch = app(StockImportService::class)->createFromRows(
            [...$this->itemRows('PESTO', $qty, ['batch_number' => 'LOT-9'])],
            (string) Str::uuid(), $this->admin
        );
        app(StockBatchSaver::class)->save($batch, $this->admin);

        return $batch->fresh();
    }

    private function open(StockImportBatch $batch): StockPrintJob
    {
        $this->actingAs($this->admin)->post(route('admin.stock-imports.print', $batch))->assertSessionHasNoErrors();

        return StockPrintJob::latest('id')->first();
    }

    private function confirm(StockPrintJob $job, ?int $count = null)
    {
        return $this->actingAs($this->admin)->post(route('admin.stock-print-jobs.confirm', $job), ['labels_printed' => $count ?? $job->units_count, 'checked' => '1']);
    }

    public function test_confirmed_print_puts_units_in_the_warehouse_and_records_who_when_and_how_many(): void
    {
        $batch = $this->savedBatch();
        $job = $this->open($batch);

        $this->assertSame('PRINT-20261214-0001', $job->job_code);
        $this->assertSame(ImportBatchStatus::Printing, $batch->fresh()->status);
        $this->assertSame(10, StockUnit::where('status', 'printing')->count());
        $this->assertSame(0, StockUnit::warehouseVisible()->count(), 'Opening the sheet is not printing');

        $this->travel(5)->minutes();
        $this->confirm($job)->assertRedirect(route('admin.warehouse.index', ['batch' => $batch->batch_code]))->assertSessionHas('status');

        $job->refresh();
        $this->assertSame(PrintJobStatus::Confirmed, $job->status);
        $this->assertSame([$this->admin->id, 10, '2026-12-14 09:05:00'], [$job->confirmed_by, $job->labels_confirmed, $job->confirmed_at->toDateTimeString()]);

        $batch->refresh();
        $this->assertSame(ImportBatchStatus::Printed, $batch->status);
        $this->assertSame($this->admin->id, $batch->printed_by);
        $this->assertSame(10, StockUnit::warehouseVisible()->count());
        $this->assertTrue(StockUnit::all()->every(fn ($u) => $u->print_count === 1 && $u->printed_at !== null));

        $unit = StockUnit::first();
        $this->assertSame(
            ['saved_pending_print', 'printing', 'printed_confirmed', 'in_warehouse'],
            $unit->movements->map(fn ($m) => $m->to_status->value)->all()
        );
        $this->assertTrue(AuditLog::where('action', 'stock_print.confirmed')->exists());
    }

    public function test_confirmation_needs_the_right_count_and_the_checkbox(): void
    {
        $job = $this->open($this->savedBatch());

        $this->confirm($job, 9)->assertSessionHasErrors('labels_printed');
        $this->actingAs($this->admin)->post(route('admin.stock-print-jobs.confirm', $job), ['labels_printed' => 10])->assertSessionHasErrors('checked');

        $this->assertSame(PrintJobStatus::Printing, $job->fresh()->status);
        $this->assertSame(0, StockUnit::warehouseVisible()->count());
    }

    public function test_a_job_can_only_be_confirmed_once(): void
    {
        $job = $this->open($this->savedBatch());
        $this->confirm($job);

        $this->confirm($job)->assertSessionHasErrors('print');
        $this->assertSame(10, StockMovement::where('to_status', 'in_warehouse')->count());
    }

    public function test_failed_print_can_be_printed_again(): void
    {
        $batch = $this->savedBatch();
        $job = $this->open($batch);

        $this->post(route('admin.stock-print-jobs.fail', $job), ['reason' => 'Printer jammed'])->assertRedirect();

        $this->assertSame(PrintJobStatus::Failed, $job->fresh()->status);
        $this->assertSame('Printer jammed', $job->fresh()->notes);
        $this->assertSame(ImportBatchStatus::PrintFailed, $batch->fresh()->status);
        $this->assertSame(10, StockUnit::where('status', 'print_failed')->count());
        $this->assertSame(0, StockUnit::warehouseVisible()->count());

        $retry = $this->open($batch);
        $this->assertSame(10, $retry->units_count);
        $this->confirm($retry);
        $this->assertSame(ImportBatchStatus::Printed, $batch->fresh()->status);
        $this->assertSame(2, $batch->printJobs()->count(), 'Both attempts are in the print history');
    }

    public function test_cancelled_print_returns_units_to_pending(): void
    {
        $batch = $this->savedBatch();
        $job = $this->open($batch);

        $this->post(route('admin.stock-print-jobs.cancel', $job))->assertRedirect();

        $this->assertSame(PrintJobStatus::Cancelled, $job->fresh()->status);
        $this->assertSame(ImportBatchStatus::PendingPrint, $batch->fresh()->status);
        $this->assertSame(10, StockUnit::where('status', 'saved_pending_print')->count());
        $this->assertSame(0, StockUnit::whereNotNull('printed_at')->count());
    }

    public function test_only_one_open_sheet_per_batch(): void
    {
        $batch = $this->savedBatch();
        $this->open($batch);

        $this->post(route('admin.stock-imports.print', $batch), [])->assertSessionHasErrors('print');
        $this->assertSame(1, StockPrintJob::count());
    }

    public function test_big_batches_print_in_several_sheets(): void
    {
        config(['stock.max_labels_per_job' => 4]);
        $batch = $this->savedBatch(10);

        $first = $this->open($batch);
        $this->assertSame(4, $first->units_count);

        // Confirming a sheet opens the next one straight away.
        $second = null;
        $this->confirm($first)->assertRedirect(route('admin.stock-print-jobs.show', $second = StockPrintJob::latest('id')->first()))
            ->assertSessionHas('status', '4 labels confirmed and In Warehouse. Next sheet: 4 of the 6 labels still to print.');
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(ImportBatchStatus::Printing, $batch->fresh()->status);
        $this->assertSame(4, StockUnit::warehouseVisible()->count());

        $this->confirm($second);
        $last = StockPrintJob::latest('id')->first();
        $this->assertSame(2, $last->units_count);
        $this->confirm($last)->assertRedirect(route('admin.warehouse.index', ['batch' => $batch->batch_code]));

        $this->assertSame(ImportBatchStatus::Printed, $batch->fresh()->status);
        $this->assertSame(10, StockUnit::warehouseVisible()->count());
        $this->post(route('admin.stock-imports.print', $batch), [])->assertSessionHasErrors('print');
    }

    public function test_reprints_are_logged_without_changing_status(): void
    {
        $batch = $this->savedBatch(3);
        $this->confirm($this->open($batch));
        $movements = StockMovement::count();

        $this->post(route('admin.stock-imports.reprint', $batch), ['label_size' => '4x6', 'reason' => 'Label torn', 'unit_codes' => 'item-000002, ITEM-999999'])
            ->assertRedirect();
        $job = StockPrintJob::latest('id')->first();
        $this->assertSame(['reprint', 1, 'Label torn', '4x6'], [$job->type, $job->units_count, $job->notes, $job->label_size]);

        $this->confirm($job);
        $this->assertSame(2, StockUnit::where('unit_code', 'ITEM-000002')->value('print_count'));
        $this->assertSame(1, StockUnit::where('unit_code', 'ITEM-000001')->value('print_count'));
        $this->assertSame(3, StockUnit::warehouseVisible()->count());
        $this->assertSame($movements, StockMovement::count(), 'A reprint is not a status change');

        $this->post(route('admin.stock-imports.reprint', $batch), ['reason' => 'All faded']);
        $this->assertSame(3, StockPrintJob::latest('id')->first()->units_count, 'Blank list reprints the whole batch');
    }

    public function test_unprinted_units_cannot_be_reprinted(): void
    {
        $batch = $this->savedBatch(3);

        $this->actingAs($this->admin)->post(route('admin.stock-imports.reprint', $batch), ['reason' => 'x'])
            ->assertSessionHasErrors('print');
        $this->assertSame(0, StockPrintJob::count());
    }

    public function test_one_4x6_label_per_item_with_its_ids_and_barcode(): void
    {
        $batch = $this->savedBatch(2);
        $job = $this->open($batch);
        $this->assertSame('4x6', $job->label_size);

        $html = $this->get(route('admin.stock-print-jobs.labels', $job))->assertOk()
            ->assertSee('size: 4in 6in', false)
            ->assertSee('ITM00000018')->assertSee('ITEM-000001')->assertSee('ITEM-000002')
            ->assertSee('WAY-20261214-000001')->assertSee('WAY-20261214-000002')
            ->assertSee('LOT-9')->assertSee($batch->batch_code)->assertSee('200 ml')
            ->getContent();
        $this->assertSame(2, substr_count($html, '<section class="label">'), 'One label per item');

        $this->get(route('admin.stock-print-jobs.show', $job))->assertOk()
            ->assertSee('Confirm Print Completed')->assertSee('Print Labels')->assertSee('Download PDF')
            ->assertSee(route('admin.stock-print-jobs.labels', [$job, 'embed' => 1]), false);
        $this->get(route('admin.stock-imports.show', $batch))->assertOk()->assertSee('Print history')->assertSee($job->job_code);
    }

    public function test_invalid_label_size_is_refused(): void
    {
        $batch = $this->savedBatch(2);

        $this->actingAs($this->admin)->post(route('admin.stock-imports.print', $batch), ['label_size' => 'A4'])->assertSessionHasErrors('label_size');
        $this->assertSame(0, StockPrintJob::count());
    }

    public function test_only_admins_can_print_or_confirm(): void
    {
        $batch = $this->savedBatch(2);
        $job = $this->open($batch);
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.stock-imports.print', $batch), [])->assertForbidden();
        $this->get(route('admin.stock-print-jobs.labels', $job))->assertForbidden();
        $this->post(route('admin.stock-print-jobs.confirm', $job), ['labels_printed' => 2, 'checked' => '1'])->assertForbidden();
        $this->post(route('admin.stock-print-jobs.cancel', $job))->assertForbidden();
        $this->assertSame(PrintJobStatus::Printing, $job->fresh()->status);
    }
}

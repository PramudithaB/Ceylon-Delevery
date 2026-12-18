<?php

namespace Tests\Feature;

use App\Enums\ImportBatchStatus;
use App\Enums\ImportRowStatus;
use App\Enums\StockUnitStatus;
use App\Jobs\SaveStockBatch;
use App\Models\AuditLog;
use App\Models\Product;
use App\Models\StockImportBatch;
use App\Models\StockMovement;
use App\Models\StockPrintJob;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\Stock\Import\StockImportService;
use App\Services\Stock\StockBatchSaver;
use App\Services\Stock\StockUnitIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\MakesItemRows;
use Tests\TestCase;

class StockBatchSaveTest extends TestCase
{
    use MakesItemRows, RefreshDatabase;

    private User $admin;

    private Product $pesto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-14 09:00:00');
        $this->admin = User::factory()->admin()->create();
        $this->pesto = Product::factory()->create(['name' => 'PESTO', 'sku' => 'CAM-01']);
        Product::factory()->create(['name' => 'BEEVER', 'sku' => null]);
    }

    private function batch(array $rows): StockImportBatch
    {
        return app(StockImportService::class)->createFromRows($rows, (string) Str::uuid(), $this->admin);
    }

    private function save(StockImportBatch $batch)
    {
        return $this->actingAs($this->admin)->post(route('admin.stock-imports.save', $batch));
    }

    public function test_small_batch_is_saved_at_once_and_label_printing_opens(): void
    {
        $batch = $this->batch([
            ...$this->itemRows('PESTO', 100),
            ...$this->itemRows('BEEVER', 20),
        ]);

        $this->save($batch)->assertRedirect()->assertSessionHas('status');

        // Saving opens the bulk printing page straight away, with one label per item.
        $job = StockPrintJob::sole();
        $this->assertSame(120, $job->units_count);
        $this->assertSame('4x6', $job->label_size);

        $batch->refresh();
        $this->assertSame(ImportBatchStatus::Printing, $batch->status);
        $this->assertSame(120, $batch->units_created);
        $this->assertNotNull($batch->processed_at);
        $this->assertSame(120, StockUnit::where('status', 'printing')->count());
        $this->assertSame(120, StockUnit::distinct()->count('barcode'));
        $this->assertSame(0, StockUnit::warehouseVisible()->count(), 'TEST 2: unprinted stock is not in the warehouse');
        $this->assertTrue(AuditLog::where('action', 'stock_import.saved')->exists());

        $this->get(route('admin.stock-imports.show', $batch))->assertOk()
            ->assertSee('ITEM-000001')->assertSee('WAY-20261214-000100')->assertDontSee('WAY-20261214-000101')->assertSee('Continue '.$job->job_code);
        $this->get(route('admin.stock-imports.show', [$batch, 'page' => 2]))->assertOk()->assertSee('WAY-20261214-000120');
        $this->get(route('admin.stock-imports.show', [$batch, 'tab' => 'rows']))->assertOk()->assertSee('Imported');
    }

    public function test_saving_twice_never_creates_duplicates(): void
    {
        $batch = $this->batch([...$this->itemRows('PESTO', 5)]);

        $this->save($batch)->assertSessionHasNoErrors();
        $this->save($batch)->assertSessionHasErrors('batch');
        $this->assertSame(5, StockUnit::count());

        $this->expectException(ValidationException::class);
        app(StockBatchSaver::class)->save($batch->fresh(), $this->admin);
    }

    public function test_saved_batches_cannot_be_edited_or_cancelled(): void
    {
        $batch = $this->batch([...$this->itemRows('PESTO', 5)]);
        $this->save($batch);

        $this->patch(route('admin.stock-imports.rows.update', [$batch, $batch->rows()->first()]), ['batch_number' => 'X'])->assertSessionHasErrors('batch');
        $this->post(route('admin.stock-imports.cancel', $batch))->assertSessionHasErrors('batch');
        $this->assertSame(ImportBatchStatus::Printing, $batch->fresh()->status);
    }

    public function test_draft_batches_cannot_be_saved(): void
    {
        $batch = $this->batch([...$this->itemRows('Nope', 5)]);

        $this->save($batch)->assertSessionHasErrors('batch');
        $this->assertSame(0, StockUnit::count());
    }

    public function test_rows_are_rechecked_before_saving_and_errors_are_kept(): void
    {
        $batch = $this->batch([...$this->itemRows('PESTO', 5)]);
        $this->pesto->update(['is_active' => false]);

        $this->save($batch)->assertSessionHasErrors('batch');

        $this->assertSame(0, StockUnit::count());
        $this->assertSame(ImportBatchStatus::Draft, $batch->fresh()->status);
        $this->assertStringContainsString('inactive', $batch->rows()->first()->errors['product_name']);
    }

    public function test_excluded_rows_are_not_saved(): void
    {
        $batch = $this->batch([
            ...$this->itemRows('PESTO', 5),
            ...$this->itemRows('Nope', 9),
        ]);
        $this->actingAs($this->admin)->post(route('admin.stock-imports.exclude-invalid', $batch));

        $this->save($batch)->assertSessionHasNoErrors();
        $this->assertSame(5, StockUnit::count());
        $this->assertSame(ImportRowStatus::Excluded, $batch->rows()->where('row_number', 6)->first()->status);
    }

    public function test_big_batch_is_queued_and_finishes_in_chunks(): void
    {
        config(['stock.sync_unit_limit' => 50]);
        Queue::fake();
        $batch = $this->batch([
            ...$this->itemRows('PESTO', 700),
            ...$this->itemRows('BEEVER', 600),
            ...$this->itemRows('PESTO', 30),
        ]);

        $this->save($batch)->assertSessionHas('status', fn ($m) => str_contains($m, 'background'));

        Queue::assertPushed(SaveStockBatch::class, fn ($job) => $job->batchId === $batch->id);
        $this->assertSame(ImportBatchStatus::Processing, $batch->fresh()->status);
        $this->assertSame(0, StockUnit::count(), 'Nothing is created until the job runs');
        $this->getJson(route('admin.stock-imports.progress', $batch))->assertJson(['status' => 'processing', 'created' => 0, 'total' => 1330]);
        $this->save($batch)->assertSessionHasErrors('batch');

        (new SaveStockBatch($batch->id, $this->admin->id))->handle(app(StockBatchSaver::class));

        $batch->refresh();
        $this->assertSame(ImportBatchStatus::PendingPrint, $batch->status);
        $this->assertSame(1330, $batch->units_created);
        $this->assertSame(1330, StockUnit::distinct()->count('unit_code'));
        $this->assertSame(1330, StockMovement::where('source', 'queue')->count());
        $this->getJson(route('admin.stock-imports.progress', $batch))->assertJson(['status' => 'saved_pending_print', 'percent' => 100]);
    }

    public function test_interrupted_job_resumes_without_duplicates(): void
    {
        config(['stock.sync_unit_limit' => 10]);
        Queue::fake();
        $batch = $this->batch([
            ...$this->itemRows('PESTO', 20),
            ...$this->itemRows('BEEVER', 30),
        ]);
        $this->save($batch);

        // The worker died after the first chunk (20 rows) was committed.
        app(StockUnitIssuer::class)->issue($batch, $batch->rows()->orderBy('row_number')->limit(20)->pluck('id'), $this->admin, 'queue');
        $this->assertSame(20, StockUnit::count());

        (new SaveStockBatch($batch->id, $this->admin->id))->handle(app(StockBatchSaver::class));

        $this->assertSame(50, StockUnit::count());
        $this->assertSame(ImportBatchStatus::PendingPrint, $batch->fresh()->status);

        // Running the job again does nothing.
        (new SaveStockBatch($batch->id, $this->admin->id))->handle(app(StockBatchSaver::class));
        $this->assertSame(50, StockUnit::count());
    }

    public function test_a_job_that_gives_up_cancels_its_units_and_frees_the_file(): void
    {
        config(['stock.sync_unit_limit' => 10]);
        Queue::fake();
        $batch = $this->batch([
            ...$this->itemRows('PESTO', 20),
            ...$this->itemRows('BEEVER', 30),
        ]);
        $batch->forceFill(['file_hash' => str_repeat('a', 64)])->save();
        $this->save($batch);
        app(StockUnitIssuer::class)->issue($batch, $batch->rows()->orderBy('row_number')->limit(20)->pluck('id'), $this->admin, 'queue');

        (new SaveStockBatch($batch->id, $this->admin->id))->failed(new \RuntimeException('Disk full'));

        $batch->refresh();
        $this->assertSame(ImportBatchStatus::Failed, $batch->status);
        $this->assertNull($batch->file_hash);
        $this->assertStringContainsString('Disk full', $batch->error_message);
        $this->assertSame(20, StockUnit::where('status', StockUnitStatus::Cancelled->value)->count(), 'Cancelled, not deleted');
        $this->assertSame(0, StockUnit::where('status', '!=', StockUnitStatus::Cancelled->value)->count());
        $this->assertSame(20, StockMovement::where('to_status', 'cancelled')->count());

        // A late retry does nothing.
        (new SaveStockBatch($batch->id, $this->admin->id))->handle(app(StockBatchSaver::class));
        $this->assertSame(20, StockUnit::count());
    }

    public function test_job_runs_on_the_sync_queue_end_to_end(): void
    {
        config(['stock.sync_unit_limit' => 10]);
        $batch = $this->batch([...$this->itemRows('PESTO', 25)]);

        $this->save($batch);

        $this->assertSame(ImportBatchStatus::PendingPrint, $batch->fresh()->status);
        $this->assertSame(25, StockUnit::count());
    }

    public function test_only_admins_can_save(): void
    {
        $batch = $this->batch([...$this->itemRows('PESTO', 5)]);

        $this->actingAs(User::factory()->create())->post(route('admin.stock-imports.save', $batch))->assertForbidden();
        $this->getJson(route('admin.stock-imports.progress', $batch))->assertForbidden();
        $this->assertSame(0, StockUnit::count());
    }
}

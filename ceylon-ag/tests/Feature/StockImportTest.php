<?php

namespace Tests\Feature;

use App\Enums\ImportBatchStatus;
use App\Enums\ImportRowStatus;
use App\Models\Product;
use App\Models\StockImportBatch;
use App\Models\User;
use App\Services\Stock\Import\StockImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Saved batches: the list and detail pages, correcting or excluding rows of a draft,
 * cancelling. The separate Excel/CSV upload page was removed: Bulk Order Entry replaces it.
 */
class StockImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-14 09:00:00');
        $this->admin = User::factory()->admin()->create();
        Product::factory()->create(['name' => 'PESTO', 'sku' => 'CAM-01', 'size' => '200 ml']);
        Product::factory()->create(['name' => 'BEEVER', 'sku' => null, 'size' => '100 ml']);
    }

    /** @param  list<array<string, string>>  $rows */
    private function draft(array $rows): StockImportBatch
    {
        return app(StockImportService::class)->createFromRows($rows, (string) Str::uuid(), $this->admin);
    }

    public function test_the_upload_page_and_its_routes_are_gone(): void
    {
        $this->actingAs($this->admin);
        foreach (['admin.stock-imports.create', 'admin.stock-imports.store', 'admin.stock-imports.manual', 'admin.stock-imports.template', 'admin.stock-imports.mapping', 'admin.stock-imports.mapping.update'] as $name) {
            $this->assertFalse(app('router')->has($name), "{$name} must not exist");
        }

        $this->get('/admin/bulk-uploads/upload')->assertNotFound();
        $this->get('/admin/bulk-uploads/template.csv')->assertNotFound();
        $this->post('/admin/bulk-uploads')->assertStatus(405);
        $this->post('/admin/bulk-uploads/manual')->assertStatus(405);

        // Nothing links to it any more; Bulk Order Entry is the way in.
        foreach ([route('admin.dashboard'), route('admin.stock-imports.index'), route('admin.warehouse.index')] as $page) {
            $this->get($page)->assertOk()->assertDontSee('bulk-uploads/upload')->assertSee(route('admin.order-entry.create'), false);
        }
    }

    public function test_rows_can_be_corrected_excluded_and_included_again(): void
    {
        $batch = $this->draft([['product_name' => 'PESTO'], ['product_name' => 'PESTOO'], ['product_name' => 'PESTO', 'received_date' => '2099-01-01']]);
        [, $typo, $badDate] = $batch->rows->all();
        $this->assertSame(2, $batch->invalid_rows);

        $this->actingAs($this->admin)->patch(route('admin.stock-imports.rows.update', [$batch, $typo]), ['product_name' => 'PESTO'])->assertRedirect();
        $this->assertSame(ImportRowStatus::Valid, $typo->fresh()->status);
        $this->assertTrue($typo->fresh()->edited);
        $this->assertSame('PESTOO', $typo->fresh()->raw['product_name'], 'Original value is kept');

        $this->post(route('admin.stock-imports.rows.toggle', [$batch, $badDate]));
        $batch->refresh();
        $this->assertSame(ImportBatchStatus::Validated, $batch->status);
        $this->assertSame([2, 0, 1, 2], [$batch->valid_rows, $batch->invalid_rows, $batch->excluded_rows, $batch->total_units]);

        $this->post(route('admin.stock-imports.rows.toggle', [$batch, $badDate]));
        $this->assertSame(ImportRowStatus::Invalid, $badDate->fresh()->status, 'Included rows are re-checked');
        $this->assertSame(ImportBatchStatus::Draft, $batch->fresh()->status);

        $this->post(route('admin.stock-imports.exclude-invalid', $batch));
        $this->assertSame(ImportBatchStatus::Validated, $batch->fresh()->status);
    }

    public function test_cancelled_batches_cannot_be_changed(): void
    {
        $batch = $this->draft([['product_name' => 'PESTO', 'batch_number' => 'LOT-1']]);
        $this->actingAs($this->admin)->post(route('admin.stock-imports.cancel', $batch));

        $this->patch(route('admin.stock-imports.rows.update', [$batch, $batch->rows->first()]), ['batch_number' => 'LOT-99'])
            ->assertSessionHasErrors('batch');
        $this->assertSame('LOT-1', $batch->rows()->first()->batch_number);
    }

    public function test_a_row_of_another_batch_cannot_be_edited_through_this_batch(): void
    {
        $a = $this->draft([['product_name' => 'PESTO', 'batch_number' => 'A']]);
        $b = $this->draft([['product_name' => 'PESTO', 'batch_number' => 'B']]);

        $this->actingAs($this->admin)->patch(route('admin.stock-imports.rows.update', [$a, $b->rows->first()]), ['batch_number' => 'C'])->assertNotFound();
    }

    public function test_pages_render(): void
    {
        $this->actingAs($this->admin)->get(route('admin.stock-imports.index'))->assertOk()->assertSee('No batches yet');
        $batch = $this->draft([['product_name' => 'PESTO']]);
        $this->get(route('admin.stock-imports.show', $batch))->assertOk()->assertSee($batch->batch_code)->assertDontSee('Columns');
    }

    public function test_only_admins_can_use_saved_batches(): void
    {
        $batch = $this->draft([['product_name' => 'PESTO']]);
        $dm = User::factory()->create();

        $this->actingAs($dm);
        $this->get(route('admin.stock-imports.index'))->assertForbidden();
        $this->get(route('admin.stock-imports.show', $batch))->assertForbidden();
        $this->post(route('admin.stock-imports.cancel', $batch))->assertForbidden();
        $this->assertSame(ImportBatchStatus::Validated, $batch->fresh()->status);

        auth()->logout();
        $this->get(route('admin.stock-imports.index'))->assertRedirect(route('login'));
    }
}

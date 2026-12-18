<?php

namespace Tests\Feature;

use App\Enums\ImportBatchStatus;
use App\Enums\StockUnitStatus;
use App\Models\StockImportBatch;
use App\Models\StockMovement;
use App\Models\StockPrintJob;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\Orders\ShippingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

/**
 * Bulk Order Entry → label printing (Print Labels and Download PDF, separately) → explicit
 * Confirm Print Completed → Bulk Order History, where old batches print again without
 * creating anything.
 */
class BulkOrderHistoryTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-18 04:30:00'); // 10:00 in Sri Lanka
        $this->admin = User::factory()->admin()->create(['name' => 'Asha Admin']);
    }

    private function snapshot(StockImportBatch $batch): array
    {
        return StockUnit::withTrashed()->where('stock_import_batch_id', $batch->id)->orderBy('id')
            ->get(['id', 'unit_code', 'waybill_code', 'barcode', 'status'])->map(fn ($u) => $u->only(['id', 'unit_code', 'waybill_code', 'barcode']) + ['status' => $u->status->value])->all();
    }

    public function test_save_print_confirm_and_history(): void
    {
        // 1-3. Paste rows and save: every row saved, each with its own codes.
        $rows = [
            $this->orderRow(['customer_name' => 'Nimal Perera', 'order_number' => 'SO-101']),
            $this->orderRow(['customer_name' => 'Kamala Silva', 'order_number' => 'SO-102', 'phone_2' => '0712345678', 'remarks' => 'Call first']),
            $this->orderRow(['customer_name' => 'Sunil Fernando', 'order_number' => 'SO-103', 'city' => 'Kandy']),
        ];
        $saved = $this->actingAs($this->admin)->postJson(route('admin.order-entry.store'), ['key' => (string) Str::uuid(), 'rows' => $rows])->assertCreated();
        $batch = StockImportBatch::sole();
        $units = $batch->units()->orderBy('id')->get();
        $this->assertCount(3, $units);
        $this->assertCount(3, $units->pluck('waybill_code')->unique());
        $this->assertSame($this->admin->id, $batch->created_by);

        // 4. Straight to that batch's printing page.
        $job = StockPrintJob::sole();
        $this->assertSame(route('admin.stock-print-jobs.show', $job), $saved->json('redirect'));
        $page = $this->get($saved->json('redirect'))->assertOk()
            ->assertSee('Print Labels')->assertSee('Download PDF')->assertSee('Confirm Print Completed');
        // 5. Print Labels opens the sheet on its own page, which opens the print dialog itself.
        $printUrl = route('admin.stock-print-jobs.labels', [$job, 'print' => 1]);
        $page->assertSee('href="'.e($printUrl).'"', false);
        $sheet = $this->get($printUrl)->assertOk()->assertSee('window.print()', false)->assertSee('SO-101')->assertSee('SO-103');
        $this->assertSame(3, substr_count($sheet->getContent(), '<section class="label">'));
        $this->get(route('admin.stock-print-jobs.labels', [$job, 'embed' => 1]))->assertOk()->assertDontSee('window.addEventListener(\'load\'', false);

        // 7. Download PDF: one PDF, one 4 × 6 in page per label, in order, a meaningful name.
        $pdf = $this->get(route('admin.stock-print-jobs.pdf', $job))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString($job->job_code, $pdf->headers->get('Content-Disposition'));
        $raw = $pdf->streamedContent();
        $this->assertSame(3, preg_match_all('/\/Type \/Page\b/', $raw));
        $this->assertStringContainsString('[0 0 288 432]', $raw, '4 × 6 inch pages');

        // 8. Nothing is In Warehouse yet: printing, downloading or reopening changes nothing.
        $before = $this->snapshot($batch);
        $this->get(route('admin.stock-imports.labels', [$batch, 'print' => 1]))->assertOk();
        $this->get(route('admin.stock-imports.labels-pdf', $batch))->assertOk();
        $this->assertSame($before, $this->snapshot($batch));
        $this->assertSame(0, StockUnit::where('status', StockUnitStatus::InWarehouse->value)->count());
        $this->get(route('admin.warehouse.index'))->assertDontSee('SO-101');

        // 9. Only Confirm Print Completed puts them In Warehouse, once.
        $this->post(route('admin.stock-print-jobs.confirm', $job), ['labels_printed' => 3, 'checked' => '1'])->assertRedirect();
        $this->assertSame([3], array_values(StockUnit::selectRaw('count(*) n')->where('status', StockUnitStatus::InWarehouse->value)->pluck('n')->all()));
        $this->assertSame([$this->admin->id, ImportBatchStatus::Printed], [$batch->fresh()->printed_by, $batch->fresh()->status]);
        $this->assertSame($this->admin->id, $job->fresh()->confirmed_by);
        $this->post(route('admin.stock-print-jobs.confirm', $job), ['labels_printed' => 3, 'checked' => '1'])->assertSessionHasErrors('print');
        $movements = StockMovement::count();

        // 10. Bulk Order History lists it.
        $list = $this->get(route('admin.bulk-history.index'))->assertOk()->assertSee($batch->batch_code)->assertSee('Print Confirmed')->assertSee('Asha Admin');
        $row = $list->viewData('batches')->first();
        $this->assertSame([3, 3, 3], [$row->parcels, $row->printed, $row->in_warehouse]);

        // Details: every parcel field, search and status filter inside the batch.
        $details = $this->get(route('admin.bulk-history.show', $batch))->assertOk()
            ->assertSee($units[0]->unit_code)->assertSee($units[0]->waybill_code)->assertSee($units[0]->barcode)
            ->assertSee('Kamala Silva')->assertSee('0712345678')->assertSee('Call first')->assertSee('Kandy')->assertSee('Rs 1,500.00')
            ->assertSee($job->job_code)->assertSee('Confirmed by');
        $this->assertCount(3, $details->viewData('parcels'));
        $this->assertCount(1, $this->get(route('admin.bulk-history.show', [$batch, 'q' => 'kamala']))->viewData('parcels'));
        $this->assertCount(1, $this->get(route('admin.bulk-history.show', [$batch, 'q' => $units[2]->waybill_code]))->viewData('parcels'));
        $this->assertCount(0, $this->get(route('admin.bulk-history.show', [$batch, 'status' => 'shipping']))->viewData('parcels'));
        $history = $this->get(route('admin.bulk-history.show', [$batch, 'tab' => 'history']))->assertOk()->viewData('history');
        $this->assertSame($movements, $history->total());

        // The batch stays linked after the parcels move on.
        app(ShippingService::class)->ship($units[0]->barcode, $this->admin, $this->rider());
        $this->assertCount(1, $this->get(route('admin.bulk-history.show', [$batch, 'status' => 'shipping']))->viewData('parcels'));

        // 11. Old batch: print and download again, nothing new is created and nothing moves.
        $before = $this->snapshot($batch);
        $this->get(route('admin.bulk-history.index'))->assertSee(e(route('admin.stock-imports.labels', [$batch, 'print' => 1])), false);
        $again = $this->get(route('admin.stock-imports.labels', [$batch, 'print' => 1]))->assertOk()->assertSee('window.print()', false)->assertSee('REPRINT');
        $this->assertSame(3, substr_count($again->getContent(), '<section class="label">'));
        $this->get(route('admin.stock-imports.labels-pdf', $batch))->assertOk();
        $this->assertSame($before, $this->snapshot($batch));
        $this->assertSame([3, 1, 1], [StockUnit::count(), StockImportBatch::count(), StockPrintJob::count()]);
    }

    public function test_filters_pagination_and_access(): void
    {
        $other = User::factory()->admin()->create(['name' => 'Bimal Admin']);
        $old = $this->enterOrders([$this->orderRow(['order_number' => 'OLD-1', 'customer_name' => 'Old Customer'])], $this->admin);
        $this->travel(1)->day();
        $new = $this->enterOrders([$this->orderRow(['order_number' => 'NEW-1'])], $other, confirm: false);
        $this->enterOrders(1, $this->admin, confirm: false);

        $ids = fn (array $q) => $this->actingAs($this->admin)->get(route('admin.bulk-history.index', $q))->assertOk()->viewData('batches')->pluck('batch_code')->all();
        $this->assertCount(3, $ids([]));
        $this->assertSame([$old->batch_code], $ids(['period' => 'yesterday']));
        $this->assertCount(2, $ids(['period' => 'today']));
        $this->assertSame([$old->batch_code], $ids(['period' => 'custom', 'from' => '2026-12-18', 'to' => '2026-12-18']));
        $this->assertSame([$new->batch_code], $ids(['admin' => $other->id]));
        $this->assertSame([$old->batch_code], $ids(['print' => 'confirmed']));
        $this->assertCount(2, $ids(['print' => 'pending']));
        $this->assertSame([$old->batch_code], $ids(['q' => 'OLD-1']));
        $this->assertSame([$old->batch_code], $ids(['q' => 'old cust']));
        $this->assertSame([$new->batch_code], $ids(['q' => $new->units()->first()->waybill_code]));
        $this->assertSame([$new->batch_code], $ids(['q' => $new->batch_code]));
        $this->get(route('admin.bulk-history.index', ['print' => 'pending', 'page' => 1]))->assertSee('print=pending', false);
        $this->get(route('admin.bulk-history.index'))->assertSee('Pending Print');

        // Unsaved drafts are not history.
        $draft = StockImportBatch::create(['batch_code' => 'BATCH-DRAFT', 'kind' => 'orders', 'source' => 'paste', 'status' => 'draft', 'created_by' => $this->admin->id]);
        $this->assertCount(3, $ids([]));
        $this->get(route('admin.bulk-history.show', $draft))->assertNotFound();

        $rider = User::factory()->create();
        $this->actingAs($rider)->get(route('admin.bulk-history.index'))->assertForbidden();
        $this->actingAs($rider)->get(route('admin.bulk-history.show', $old))->assertForbidden();
        $this->actingAs($rider)->get(route('admin.stock-imports.labels', $old))->assertForbidden();
    }
}

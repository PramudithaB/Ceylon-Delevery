<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\StockPrintJob;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

/** Download All Labels (PDF): 4 × 6 in, one label per page, and it marks nothing as printed. */
class LabelPdfTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-17 10:30:00');
        $this->admin = User::factory()->admin()->create();
    }

    /** @return array{pages: list<string>, raw: string} page texts (decompressed content streams) */
    private function readPdf(string $pdf): array
    {
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringEndsWith("%%EOF\n", $pdf);
        preg_match_all('/\/Filter \/FlateDecode >>\nstream\n(.*?)\nendstream/s', $pdf, $m);

        return ['pages' => array_map(fn ($s) => gzuncompress($s), $m[1]), 'raw' => $pdf];
    }

    private function download(StockPrintJob $job)
    {
        return $this->actingAs($this->admin)->get(route('admin.stock-print-jobs.pdf', $job));
    }

    public function test_the_pdf_has_one_4x6_label_per_order_with_its_own_ids_and_barcode(): void
    {
        $this->enterOrders([
            $this->orderRow(['order_number' => 'P-1', 'customer_name' => 'Nimal Perera', 'city' => 'Kandy', 'cod_amount' => '2450.50']),
            $this->orderRow(['order_number' => 'P-2', 'customer_name' => 'Kamala (Mrs) Silva', 'cod_amount' => '0']),
            $this->orderRow(['order_number' => 'P-3']),
        ], $this->admin, confirm: false);
        $job = StockPrintJob::sole();

        $res = $this->download($job)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame('attachment; filename=CeylonAG_Bulk_Labels_2026-12-17_10-30_'.$job->job_code.'.pdf', $res->headers->get('Content-Disposition'));

        $pdf = $this->readPdf($res->streamedContent());
        $this->assertCount(3, $pdf['pages'], 'One page per label');
        $this->assertSame(3, preg_match_all('/\/Type \/Page \/Parent 2 0 R \/MediaBox \[0 0 288 432\]/', $pdf['raw']), 'Every page is exactly 4 × 6 in');
        $this->assertStringContainsString('/Count 3', $pdf['raw']);
        $this->assertSame(1, substr_count($pdf['raw'], '/Subtype /Image'), 'The logo is stored once');

        foreach (StockUnit::orderBy('id')->get() as $i => $unit) {
            $page = $pdf['pages'][$i];
            foreach ([$unit->unit_code, $unit->waybill_code, $unit->barcode, $unit->order_number] as $value) {
                $this->assertStringContainsString("({$value})", $page, 'Page '.($i + 1)." shows {$value}");
            }
            $this->assertStringContainsString('('.($i + 1).' / 3)', $page);
            $this->assertGreaterThan(20, substr_count($page, ' re f'), 'Barcode bars are drawn');
        }
        $this->assertStringContainsString('(Nimal Perera)', $pdf['pages'][0]);
        $this->assertStringContainsString('(KANDY)', $pdf['pages'][0]);
        $this->assertStringContainsString('(2,450.50)', $pdf['pages'][0]);
        $this->assertStringContainsString('(Kamala \\(Mrs\\) Silva)', $pdf['pages'][1], 'Brackets are escaped');
        $this->assertStringContainsString('(NO COD)', $pdf['pages'][1]);
    }

    public function test_downloading_marks_nothing_as_printed(): void
    {
        $this->enterOrders(3, $this->admin, confirm: false);
        $job = StockPrintJob::sole();

        $this->download($job)->assertOk();
        $this->download($job)->assertOk();
        $this->get(route('admin.stock-print-jobs.labels', $job))->assertOk();

        $this->assertTrue($job->fresh()->isOpen());
        $this->assertNull($job->fresh()->confirmed_at);
        $this->assertSame(3, StockUnit::where('status', 'printing')->count());
        $this->assertSame(0, StockUnit::whereNotNull('printed_at')->count());
        $this->assertSame([], $this->get(route('admin.warehouse.index'))->viewData('units')->items());
        $this->assertSame(3, StockUnit::count(), 'No records created');
        $this->assertSame(2, AuditLog::where('action', 'stock_print.pdf_downloaded')->count(), 'Downloads are logged');

        // Only Confirm Print Completed puts them In Warehouse, with the Admin and the time.
        $this->post(route('admin.stock-print-jobs.confirm', $job), ['labels_printed' => 3, 'checked' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(3, StockUnit::where('status', 'in_warehouse')->where('print_confirmed_by', $this->admin->id)->whereNotNull('printed_at')->count());
    }

    public function test_the_print_page_offers_both_actions_and_the_confirmation(): void
    {
        $this->enterOrders(2, $this->admin, confirm: false);
        $job = StockPrintJob::sole();

        $this->actingAs($this->admin)->get(route('admin.stock-print-jobs.show', $job))->assertOk()
            ->assertSee('Print Labels')->assertSee('Download PDF')
            ->assertSee(route('admin.stock-print-jobs.pdf', $job), false)
            ->assertSee('Confirm Print Completed')
            ->assertSee('Printing or downloading does not put the orders In Warehouse');

        // The print sheet: 4 × 6 pages, no margins, no blank page after the last label.
        $this->get(route('admin.stock-print-jobs.labels', [$job, 'print' => 1]))->assertOk()
            ->assertSee('@page { size: 4in 6in; margin: 0; }', false)
            ->assertSee('.label:last-of-type { page-break-after: auto', false);
    }

    public function test_the_batch_pdf_has_every_label_of_all_its_sheets(): void
    {
        config(['stock.max_labels_per_job' => 4]);
        $batch = $this->enterOrders(10, $this->admin, confirm: false);
        $this->assertSame(4, StockPrintJob::sole()->units_count);

        $res = $this->actingAs($this->admin)->get(route('admin.stock-imports.labels-pdf', $batch))->assertOk();
        $this->assertStringStartsWith('attachment; filename=CeylonAG_Bulk_Labels_2026-12-17_10-30_'.$batch->batch_code, $res->headers->get('Content-Disposition'));
        $pdf = $this->readPdf($res->streamedContent());

        $this->assertCount(10, $pdf['pages']);
        $barcodes = StockUnit::orderBy('id')->pluck('barcode')->all();
        foreach ($pdf['pages'] as $i => $page) {
            $this->assertStringContainsString("({$barcodes[$i]})", $page);
        }
        $this->get(route('admin.stock-imports.show', $batch))->assertSee('Download PDF');
        $this->assertSame(6, StockUnit::where('status', 'saved_pending_print')->count(), 'Still not printed');
    }

    public function test_a_large_sheet_is_generated_quickly(): void
    {
        $this->enterOrders(2000, $this->admin, confirm: false);
        $job = StockPrintJob::sole();

        $started = microtime(true);
        $pdf = $this->download($job)->assertOk()->streamedContent();
        $this->assertLessThan(30, microtime(true) - $started);
        $this->assertSame(2000, substr_count($pdf, '/Type /Page /Parent'));
        $this->assertSame(2000, StockUnit::distinct()->count('barcode'));
    }

    public function test_only_admins_can_download(): void
    {
        $batch = $this->enterOrders(1, $this->admin, confirm: false);
        $job = StockPrintJob::sole();

        $this->actingAs(User::factory()->create());
        $this->get(route('admin.stock-print-jobs.pdf', $job))->assertForbidden();
        $this->get(route('admin.stock-imports.labels-pdf', $batch))->assertForbidden();

        auth()->logout();
        $this->get(route('admin.stock-print-jobs.pdf', $job))->assertRedirect(route('login'));
    }
}

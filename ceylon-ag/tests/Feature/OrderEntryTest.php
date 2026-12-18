<?php

namespace Tests\Feature;

use App\Enums\ImportBatchStatus;
use App\Models\ApiClient;
use App\Models\AuditLog;
use App\Models\StockImportBatch;
use App\Models\StockPrintJob;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\Stock\StockCodeGenerator;
use App\Services\Stock\StockPrintService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrderEntryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-16 09:00:00');
        $this->admin = User::factory()->admin()->create();
    }

    /** A row as Excel columns arrive: Order Number … Remarks. */
    private function order(array $overrides = []): array
    {
        static $n = 0;
        $n++;

        return [
            'order_number' => "ORD-{$n}", 'customer_name' => "Customer {$n}", 'address' => "No {$n}, Temple Road, Nugegoda",
            'description' => 'PESTO 200 ml × 2', 'phone' => '0771234567', 'phone_2' => '', 'cod_amount' => '1500',
            'city' => 'Nugegoda', 'remarks' => '', ...$overrides,
        ];
    }

    private function save(array $rows, ?string $key = null)
    {
        return $this->actingAs($this->admin)->postJson(route('admin.order-entry.store'), ['key' => $key ?? (string) Str::uuid(), 'rows' => $rows]);
    }

    // The page

    public function test_page_shows_the_paste_grid_columns_in_transexpress_order(): void
    {
        $this->actingAs($this->admin)->get(route('admin.order-entry.create'))->assertOk()
            ->assertSee('Bulk Order Entry')->assertSee('Paste Data from Excel')->assertSee('Save All Orders')
            ->assertSeeInOrder(['Order Number', 'Customer Name', 'Address', 'Order Description', 'Customer First Phone No', 'Customer Second Phone No', 'COD Amount', 'City', 'Remarks'])
            ->assertSee('Nuwara Eliya')
            ->assertDontSee('type="file"', false);

        $this->get(route('admin.dashboard'))->assertSee(route('admin.order-entry.create'));
    }

    public function test_only_admins_can_use_bulk_order_entry(): void
    {
        $deliveryMan = User::factory()->create();

        $this->actingAs($deliveryMan)->get(route('admin.order-entry.create'))->assertForbidden();
        $this->actingAs($deliveryMan)->postJson(route('admin.order-entry.store'), ['key' => (string) Str::uuid(), 'rows' => [$this->order()]])->assertForbidden();
        $this->actingAs($deliveryMan)->postJson(route('admin.order-entry.check'), ['rows' => [$this->order()]])->assertForbidden();
        $this->assertSame(0, StockUnit::count());
    }

    // City suggestions

    public function test_city_suggestions_come_from_the_address(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.order-entry.cities'), ['addresses' => [
            3 => '45/2 Kandy Road, Kadawatha', 7 => 'Near Galle Road', 9 => 'Galle Kandy Matara',
        ]])->assertOk()
            ->assertJsonPath('matches.3.city', 'Kadawatha')
            ->assertJsonPath('matches.3.district', 'Gampaha')
            ->assertJsonPath('matches.7.city', null)
            ->assertJsonPath('matches.9.city', null)
            ->assertJsonCount(3, 'matches.9.candidates');
    }

    // Checking

    public function test_check_marks_every_problem_on_its_row_and_cell(): void
    {
        $rows = [
            $this->order(['order_number' => 'A-1', 'phone' => '771234567', 'phone_2' => '+94 71 234 5678', 'cod_amount' => 'Rs. 1,250.5', 'city' => 'colombo 7']),
            $this->order(['order_number' => '', 'customer_name' => '', 'phone' => '12345', 'cod_amount' => 'free', 'city' => '']),
            array_fill_keys(['order_number', 'customer_name', 'address', 'description', 'phone', 'phone_2', 'cod_amount', 'city', 'remarks'], ''),
            $this->order(['order_number' => 'A-1', 'city' => 'Atlantis']),
        ];

        $res = $this->actingAs($this->admin)->postJson(route('admin.order-entry.check'), ['rows' => $rows])->assertOk();

        // Row 1: cleaned values
        $res->assertJsonPath('rows.0.errors', [])
            ->assertJsonPath('rows.0.values.phone', '0771234567')
            ->assertJsonPath('rows.0.values.phone_2', '0712345678')
            ->assertJsonPath('rows.0.values.cod_amount', '1250.50')
            ->assertJsonPath('rows.0.values.city', 'Colombo 07');

        // Row 2: every missing or wrong cell, and a city suggestion from its address
        $this->assertEqualsCanonicalizing(['order_number', 'customer_name', 'phone', 'cod_amount', 'city'], array_keys($res->json('rows.1.errors')));
        $res->assertJsonPath('rows.1.suggested_city', 'Nugegoda');

        // Row 3 is blank: not an order, not an error, and it keeps its place
        $res->assertJsonPath('rows.2', null);

        // Row 4: same Order Number as row 1; unknown city is only a warning
        $res->assertJsonPath('rows.3.errors.order_number', 'Order Number A-1 is also on row 1.')
            ->assertJsonPath('rows.3.warnings.city', '"Atlantis" is not in the city list. Check the spelling.');

        // Only changed rows are sent again, keyed by their row on screen: numbers stay right.
        $this->postJson(route('admin.order-entry.check'), ['rows' => ['7' => $this->order(['order_number' => 'A-9']), '12' => $this->order(['order_number' => 'A-9'])]])
            ->assertOk()->assertJsonPath('rows.12.errors.order_number', 'Order Number A-9 is also on row 8.');

        $this->assertSame(0, StockImportBatch::count(), 'Checking saves nothing');
    }

    // Saving

    public function test_save_all_registers_each_order_as_one_item_and_opens_label_printing(): void
    {
        $rows = [];
        foreach (range(1, 120) as $i) {
            $rows[] = $this->order(['order_number' => "CA-{$i}", 'customer_name' => "Customer {$i}", 'cod_amount' => $i % 2 ? '2450.00' : '', 'remarks' => $i === 5 ? 'Call before delivery' : '']);
        }

        $res = $this->save($rows)->assertCreated()->assertJsonPath('orders', 120);

        $batch = StockImportBatch::sole();
        $job = StockPrintJob::sole();
        $res->assertJsonPath('redirect', route('admin.stock-print-jobs.show', $job));

        $this->assertSame([StockImportBatch::KIND_ORDERS, 'paste', ImportBatchStatus::Printing], [$batch->kind, $batch->source->value, $batch->status]);
        $this->assertSame([120, '4x6'], [$job->units_count, $job->label_size]);

        $units = StockUnit::orderBy('id')->get();
        $this->assertCount(120, $units);
        foreach (['unit_code', 'waybill_code', 'barcode', 'order_number'] as $column) {
            $this->assertCount(120, $units->pluck($column)->unique(), "Every order has its own {$column}");
        }
        $this->assertTrue($units->every(fn ($u) => StockCodeGenerator::isValidBarcode($u->barcode)));
        $this->assertTrue($units->every(fn ($u) => $u->product_id === null && $u->status->value === 'printing'));

        $first = $units->first();
        $this->assertSame(['CA-1', 'Customer 1', 'Nugegoda', '0771234567', '2450.00', 'PESTO 200 ml × 2'],
            [$first->order_number, $first->customer_name, $first->city, $first->customer_phone, $first->cod_amount, $first->order_description]);
        $this->assertSame('0.00', $units[1]->cod_amount, 'Empty COD is saved as 0');
        $this->assertSame('Call before delivery', $units[4]->remarks);
        $this->assertTrue(AuditLog::where('action', 'order_entry.saved')->exists());

        // Labels: one 4 × 6 label per order, with the delivery details
        $this->get(route('admin.stock-print-jobs.show', $job))->assertOk()->assertSee('120 orders saved as '.$batch->batch_code);
        $this->get(route('admin.stock-print-jobs.labels', $job))->assertOk()
            ->assertSee('Delivery label')->assertSee('Customer 1')->assertSee('NO COD')->assertSee('2,450.00')->assertSee('CA-120')
            ->assertSee($first->barcode)->assertSee($first->waybill_code);
    }

    public function test_orders_reach_in_warehouse_only_after_the_print_is_confirmed(): void
    {
        $this->save([$this->order(['order_number' => 'W-1', 'customer_name' => 'Nimal Perera', 'phone' => '0712223334', 'city' => 'Kandy'])])->assertCreated();
        $job = StockPrintJob::sole();
        $unit = StockUnit::sole();

        $this->get(route('admin.warehouse.index'))->assertDontSee('W-1');
        $this->get(route('admin.warehouse.index', ['q' => 'W-1']))->assertSee('Items appear here only after their label printing is confirmed');
        $this->assertSame(0, $this->get(route('admin.warehouse.index', ['q' => 'W-1']))->viewData('units')->total());

        $this->get(route('admin.stock-print-jobs.labels', $job));
        $this->post(route('admin.stock-print-jobs.confirm', $job), ['labels_printed' => 1, 'checked' => '1'])->assertSessionHasNoErrors();

        $this->assertSame('in_warehouse', $unit->fresh()->status->value);
        $this->assertSame($this->admin->id, $job->fresh()->confirmed_by);
        $this->get(route('admin.warehouse.index'))->assertSee('W-1')->assertSee('Nimal Perera')->assertSee('Kandy');
        foreach (['W-1', 'nimal', '0712223334', '712223334', 'kandy', $unit->barcode] as $q) {
            $this->assertSame(1, $this->get(route('admin.warehouse.index', ['q' => $q]))->viewData('units')->total(), "Search {$q}");
        }
        $this->get(route('admin.stock-units.show', $unit))->assertOk()->assertSee('Nimal Perera')->assertSee('Order Number');
    }

    public function test_one_bad_row_saves_nothing_and_errors_point_at_the_rows_on_screen(): void
    {
        $blank = array_fill_keys(['order_number', 'customer_name', 'address', 'description', 'phone', 'phone_2', 'cod_amount', 'city', 'remarks'], '');

        $this->save([$this->order(), $blank, $this->order(), $this->order(['phone' => '123'])])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['rows.3.phone'])
            ->assertJsonMissingValidationErrors(['rows.2.phone']);

        $this->assertSame([0, 0, 0], [StockImportBatch::count(), StockUnit::count(), StockPrintJob::count()], 'All or nothing');
    }

    public function test_the_same_page_saved_twice_registers_the_orders_once(): void
    {
        $key = (string) Str::uuid();
        $rows = [$this->order(['order_number' => 'D-1']), $this->order(['order_number' => 'D-2'])];

        $first = $this->save($rows, $key)->assertCreated();
        $this->save($rows, $key)->assertOk()->assertJsonPath('replayed', true)->assertJsonPath('redirect', $first->json('redirect'));

        $this->assertSame(1, StockImportBatch::count());
        $this->assertSame(2, StockUnit::count());
    }

    public function test_an_order_number_can_never_be_registered_twice(): void
    {
        $this->save([$this->order(['order_number' => 'DUP-9'])])->assertCreated();

        $this->save([$this->order(['order_number' => 'NEW-1']), $this->order(['order_number' => 'DUP-9'])])
            ->assertUnprocessable()
            ->assertJsonPath('errors', ['rows.1.order_number' => ['Order Number DUP-9 is already registered as ITEM-000001 ('.StockImportBatch::first()->batch_code.').']]);

        $this->assertSame(1, StockUnit::count());
    }

    public function test_empty_and_oversized_pastes_are_refused(): void
    {
        $blank = array_fill_keys(['order_number', 'customer_name'], '');
        $this->save([$blank, $blank])->assertUnprocessable()->assertJsonValidationErrors('rows');

        config(['stock.max_order_rows' => 3]);
        $this->save(array_map(fn ($i) => $this->order(), range(1, 4)))->assertUnprocessable()->assertJsonValidationErrors('rows');
        config(['stock.max_order_rows' => 20000, 'stock.order_part_rows' => 2]);
        $this->save(array_map(fn ($i) => $this->order(), range(1, 3)))->assertUnprocessable()->assertJsonValidationErrors('rows');
        $this->assertSame(0, StockUnit::count());
    }

    // API

    public function test_api_orders_use_the_same_rules_ids_and_printing(): void
    {
        [, $token] = ApiClient::issue('Shop', $this->admin);
        $headers = ['Authorization' => "Bearer {$token}"];
        $send = fn (array $items, ?string $key = null) => $this->withHeaders($headers + ['Idempotency-Key' => $key ?? (string) Str::uuid()])
            ->postJson('/api/v1/orders', ['items' => $items]);

        // Same checks as the paste page
        $send([$this->order(['order_number' => 'API-1', 'phone' => '999'])])->assertUnprocessable()
            ->assertJsonPath('message', 'Some orders are invalid. No orders were registered.')
            ->assertJsonPath('errors', ['items.0.phone' => ['Customer First Phone No "999" is not a Sri Lankan phone number (10 digits, e.g. 0771234567).']]);

        $key = (string) Str::uuid();
        $items = [$this->order(['order_number' => 'API-1', 'cod_amount' => 990]), $this->order(['order_number' => 'API-2'])];
        $send($items, $key)->assertCreated()->assertJsonPath('data.items_created', 2)->assertJsonPath('data.status', 'saved_pending_print');
        $send($items, $key)->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        $send([$items[0]], $key)->assertStatus(409);

        // Already registered, whether through the API or the paste page
        $this->save([$this->order(['order_number' => 'WEB-1'])])->assertCreated();
        $send([$this->order(['order_number' => 'WEB-1'])])->assertUnprocessable();
        $this->assertSame(3, StockUnit::count());

        // Not readable until printed and confirmed, like every item
        $this->withHeaders($headers)->getJson('/api/v1/items')->assertJsonPath('meta.total', 0);
        $batch = StockImportBatch::where('source', 'api')->where('status', 'saved_pending_print')->sole();
        $printing = app(StockPrintService::class);
        $printing->confirm($printing->open($batch, $this->admin, '4x6'), $this->admin, 2);

        $this->withHeaders($headers)->getJson('/api/v1/items/API-1')->assertOk()
            ->assertJsonPath('data.product', null)
            ->assertJsonPath('data.order.order_number', 'API-1')
            ->assertJsonPath('data.order.cod_amount', '990.00')
            ->assertJsonPath('data.order.city', 'Nugegoda')
            ->assertJsonPath('data.status', 'IN_WAREHOUSE');
    }

    public function test_item_uploads_and_the_item_api_still_work_with_order_items_present(): void
    {
        $this->save([$this->order(['order_number' => 'MIX-1'])])->assertCreated();

        $this->actingAs($this->admin)->get(route('admin.stock-imports.index'))->assertOk()->assertSee('Bulk Order Entry');
        $this->get(route('admin.stock-imports.show', [StockImportBatch::sole(), 'tab' => 'rows']))->assertOk()->assertSee('MIX-1');
        $this->get(route('admin.stock-imports.show', StockImportBatch::sole()))->assertOk()->assertSee('Order MIX-1');
    }

    // Big pastes

    public function test_big_saves_arrive_in_parts_and_are_saved_together(): void
    {
        config(['stock.order_part_rows' => 50, 'stock.max_labels_per_job' => 40, 'stock.sync_unit_limit' => 30]);
        $key = (string) Str::uuid();
        $blank = array_fill_keys(['order_number', 'customer_name', 'address', 'description', 'phone', 'phone_2', 'cod_amount', 'city', 'remarks'], '');

        // 130 orders on screen rows 0…134 with blank rows 10…14 in between, sent as 3 parts.
        $screen = [];
        for ($i = 0; $i < 135; $i++) {
            $screen[$i] = $i >= 10 && $i < 15 ? $blank : $this->order(['order_number' => 'BIG-'.$i]);
        }
        $parts = array_chunk($screen, 50, true);
        $this->actingAs($this->admin);
        foreach ($parts as $p => $rows) {
            $this->postJson(route('admin.order-entry.part'), ['key' => $key, 'part' => $p, 'rows' => $rows])->assertOk()->assertJsonPath('rows', count($rows));
        }
        $this->assertSame(0, StockUnit::count(), 'Parts alone save nothing');

        // A missing part saves nothing.
        $this->postJson(route('admin.order-entry.store'), ['key' => (string) Str::uuid(), 'parts' => 3])->assertUnprocessable()
            ->assertJsonValidationErrors(['rows' => 'Part of the orders did not arrive. Nothing was saved: save again.']);

        $this->postJson(route('admin.order-entry.store'), ['key' => $key, 'parts' => count($parts), 'kept' => 2])->assertCreated()->assertJsonPath('orders', 130);

        // Saved straight away (not queued), in screen order, every order with its own IDs.
        $units = StockUnit::orderBy('id')->get();
        $this->assertCount(130, $units);
        $this->assertSame('BIG-0', $units->first()->order_number);
        $this->assertSame('BIG-15', $units[10]->order_number, 'Blank rows are skipped, nothing shifts');
        $this->assertSame('BIG-134', $units->last()->order_number);
        foreach (['unit_code', 'waybill_code', 'barcode', 'order_number'] as $column) {
            $this->assertSame(130, $units->pluck($column)->unique()->count(), "{$column} is unique");
        }
        $this->assertSame(ImportBatchStatus::Printing, StockImportBatch::sole()->status);
        $this->assertSame(40, StockPrintJob::sole()->units_count, 'First sheet of 4');
        $this->assertStringContainsString('2 orders with errors were not saved', session('status'));
        $this->assertNull(cache()->get("order-entry:{$this->admin->id}:{$key}:0"), 'Parts are cleared after saving');

        // Resending the same save returns the first result.
        $this->postJson(route('admin.order-entry.store'), ['key' => $key, 'parts' => 3])->assertOk()->assertJsonPath('replayed', true);
        $this->assertSame(130, StockUnit::count());
    }

    public function test_errors_in_a_big_save_point_at_rows_on_screen_and_save_nothing(): void
    {
        config(['stock.order_part_rows' => 50]);
        $key = (string) Str::uuid();
        $screen = [];
        for ($i = 0; $i < 120; $i++) {
            $screen[$i] = $this->order(['order_number' => 'E-'.$i]);
        }
        $screen[3]['order_number'] = 'E-110'; // the same number as row 111
        $screen[77]['phone'] = '12';

        $this->actingAs($this->admin);
        foreach (array_chunk($screen, 50, true) as $p => $rows) {
            $this->postJson(route('admin.order-entry.part'), ['key' => $key, 'part' => $p, 'rows' => $rows])->assertOk();
        }
        $this->postJson(route('admin.order-entry.store'), ['key' => $key, 'parts' => 3])->assertUnprocessable()
            ->assertJsonValidationErrors(['rows.77.phone', 'rows.110.order_number']);
        $this->assertSame(0, StockUnit::count());
    }

    public function test_a_paste_of_several_thousand_orders_saves_at_once(): void
    {
        $rows = [];
        for ($i = 0; $i < 3000; $i++) {
            $rows[] = $this->order(['order_number' => 'K-'.$i]);
        }
        $key = (string) Str::uuid();
        $this->actingAs($this->admin);
        foreach (array_chunk($rows, 1000, true) as $p => $part) {
            $this->postJson(route('admin.order-entry.part'), ['key' => $key, 'part' => $p, 'rows' => $part])->assertOk();
        }

        $started = microtime(true);
        $this->postJson(route('admin.order-entry.store'), ['key' => $key, 'parts' => 3])->assertCreated();
        $this->assertLessThan(60, microtime(true) - $started);
        $this->assertSame(3000, StockUnit::count());
        $this->assertSame(2000, StockPrintJob::sole()->units_count);

        // Confirm sheet 1 → sheet 2 opens; confirm it → all 3,000 In Warehouse.
        $this->post(route('admin.stock-print-jobs.confirm', StockPrintJob::sole()), ['labels_printed' => 2000, 'checked' => '1']);
        $next = StockPrintJob::latest('id')->first();
        $this->assertSame(1000, $next->units_count);
        $this->post(route('admin.stock-print-jobs.confirm', $next), ['labels_printed' => 1000, 'checked' => '1']);
        $this->assertSame(3000, StockUnit::where('status', 'in_warehouse')->count());
    }
}

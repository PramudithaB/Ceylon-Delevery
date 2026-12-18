<?php

namespace Tests\Feature;

use App\Enums\ParcelStatus;
use App\Enums\PaymentMethod;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Parcel;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ParcelManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Product $pesto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->pesto = Product::factory()->create(['name' => 'PESTO', 'sku' => 'CAM-01', 'price' => '1890.00']);
    }

    // Creating

    public function test_admin_creates_a_parcel_with_server_side_pricing(): void
    {
        $this->travelTo('2026-12-14 10:00:00');

        $response = $this->actingAs($this->admin)->post(route('admin.parcels.store'), $this->payload([
            'items' => [['product_id' => $this->pesto->id, 'quantity' => 2, 'unit_price' => '1.00']],
            'delivery_fee' => '350',
            'discount' => '80.50',
            'subtotal' => '1.00', // ignored: totals are never taken from the browser
            'total_amount' => '1.00',
        ]));

        $parcel = Parcel::firstOrFail();
        $response->assertRedirect(route('admin.parcels.show', $parcel));

        $this->assertSame('CAG2612140001', $parcel->tracking_number);
        $this->assertSame($parcel->tracking_number, $parcel->barcode);
        $this->assertSame('3780.00', $parcel->subtotal);
        $this->assertSame('350.00', $parcel->delivery_fee);
        $this->assertSame('80.50', $parcel->discount);
        $this->assertSame('4049.50', $parcel->total_amount);
        $this->assertSame('4049.50', $parcel->cod_amount, 'COD defaults to the total');
        $this->assertSame(ParcelStatus::Created, $parcel->status);
        $this->assertSame($this->admin->id, $parcel->created_by);

        $item = $parcel->items->sole();
        $this->assertSame('PESTO', $item->product_name);
        $this->assertSame('1890.00', $item->unit_price);

        $this->assertSame('0771234567', $parcel->customer->phone);
        $this->assertTrue(AuditLog::where('action', 'parcel.created')->where('auditable_id', $parcel->id)->exists());
    }

    public function test_create_and_print_goes_to_the_label(): void
    {
        $response = $this->actingAs($this->admin)->post(route('admin.parcels.store'), $this->payload(['print_label' => 1]));

        $response->assertRedirect(route('admin.parcels.label', Parcel::first()));
    }

    public function test_returning_customer_is_matched_by_phone_in_any_format(): void
    {
        $customer = Customer::factory()->create(['phone' => '0771234567', 'name' => 'Old Name']);

        $this->actingAs($this->admin)->post(route('admin.parcels.store'), $this->payload([
            'phone' => '+94 77 123 4567',
            'name' => 'Nimal Perera',
        ]))->assertSessionHasNoErrors();

        $this->assertSame(1, Customer::count());
        $this->assertSame($customer->id, Parcel::first()->customer_id);
        $this->assertSame('Nimal Perera', $customer->fresh()->name);
    }

    public function test_non_cod_parcel_has_nothing_to_collect_by_default(): void
    {
        $this->actingAs($this->admin)->post(route('admin.parcels.store'), $this->payload([
            'payment_method' => PaymentMethod::BankTransfer->value,
        ]))->assertSessionHasNoErrors();

        $this->assertSame('0.00', Parcel::first()->cod_amount);
    }

    public function test_product_without_a_price_cannot_be_added(): void
    {
        $beever = Product::factory()->create(['name' => 'BEEVER', 'sku' => null, 'price' => null]);

        $this->actingAs($this->admin)->post(route('admin.parcels.store'), $this->payload([
            'items' => [['product_id' => $beever->id, 'quantity' => 1]],
        ]))->assertSessionHasErrors('items');

        $this->assertSame(0, Parcel::count());
    }

    public function test_parcels_are_not_limited_by_stock_levels(): void
    {
        // There is no stock management: a parcel is never refused for lack of stock.
        $this->actingAs($this->admin)->post(route('admin.parcels.store'), $this->payload([
            'items' => [['product_id' => $this->pesto->id, 'quantity' => 6], ['product_id' => $this->pesto->id, 'quantity' => 6]],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(12, Parcel::firstOrFail()->items->sole()->quantity, 'Repeated product rows are merged');
    }

    public function test_amounts_are_validated(): void
    {
        $this->actingAs($this->admin)->post(route('admin.parcels.store'), $this->payload(['discount' => '99999']))
            ->assertSessionHasErrors('discount');

        $this->actingAs($this->admin)->post(route('admin.parcels.store'), $this->payload(['cod_amount' => '99999']))
            ->assertSessionHasErrors('cod_amount');

        $this->actingAs($this->admin)->post(route('admin.parcels.store'), $this->payload(['delivery_fee' => '-5']))
            ->assertSessionHasErrors('delivery_fee');

        $this->actingAs($this->admin)->post(route('admin.parcels.store'), $this->payload(['phone' => '12345']))
            ->assertSessionHasErrors('phone');

        $this->actingAs($this->admin)->post(route('admin.parcels.store'), $this->payload(['items' => []]))
            ->assertSessionHasErrors('items');

        $this->assertSame(0, Parcel::count());
    }

    // Access

    public function test_delivery_men_cannot_use_any_admin_parcel_screen(): void
    {
        $dm = User::factory()->create();
        $parcel = $this->makeParcel();
        $parcel->forceFill(['assigned_to' => $dm->id])->save();

        $this->actingAs($dm);
        $this->get(route('admin.parcels.index'))->assertForbidden();
        $this->get(route('admin.parcels.create'))->assertForbidden();
        $this->get(route('admin.parcels.show', $parcel))->assertForbidden();
        $this->get(route('admin.parcels.label', $parcel))->assertForbidden();
        $this->get(route('admin.parcels.export'))->assertForbidden();
        $this->post(route('admin.parcels.store'), $this->payload())->assertForbidden();
        $this->put(route('admin.parcels.update', $parcel), $this->payload())->assertForbidden();
        $this->post(route('admin.parcels.cancel', $parcel), ['reason' => 'x'])->assertForbidden();
        $this->get(route('admin.customers.lookup', ['phone' => '0771234567']))->assertForbidden();
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('admin.parcels.index'))->assertRedirect('/login');
    }

    // Listing, searching, filtering

    public function test_list_search_and_filters(): void
    {
        $dm = User::factory()->create(['name' => 'Kamal Rider']);
        $a = $this->makeParcel(['name' => 'Sunil Silva', 'phone' => '0711111111']);
        $b = $this->makeParcel(['name' => 'Anoma Fernando', 'phone' => '0722222222']);
        $b->transitionTo(ParcelStatus::AtWarehouse, $this->admin);
        $b->forceFill(['assigned_to' => $dm->id])->save();

        $this->actingAs($this->admin);

        $this->get(route('admin.parcels.index'))->assertOk()->assertSee($a->tracking_number)->assertSee($b->tracking_number);
        $this->get(route('admin.parcels.index', ['q' => 'Sunil']))->assertSee($a->tracking_number)->assertDontSee($b->tracking_number);
        $this->get(route('admin.parcels.index', ['q' => '0722222222']))->assertSee($b->tracking_number)->assertDontSee($a->tracking_number);
        $this->get(route('admin.parcels.index', ['q' => $b->tracking_number]))->assertSee('Anoma');
        $this->get(route('admin.parcels.index', ['status' => 'at_warehouse']))->assertSee($b->tracking_number)->assertDontSee($a->tracking_number);
        $this->get(route('admin.parcels.index', ['delivery_man' => $dm->id]))->assertSee($b->tracking_number)->assertDontSee($a->tracking_number);
        $this->get(route('admin.parcels.index', ['delivery_man' => 'none']))->assertSee($a->tracking_number)->assertDontSee($b->tracking_number);
        $this->get(route('admin.parcels.index', ['payment_status' => 'paid']))->assertDontSee($a->tracking_number);
        $this->get(route('admin.parcels.index', ['from' => now()->addDay()->toDateString()]))->assertDontSee($a->tracking_number);
        $this->get(route('admin.parcels.index', ['status' => 'not-a-status', 'from' => 'garbage']))->assertOk();
    }

    public function test_detail_page_shows_barcode_items_and_history(): void
    {
        $parcel = $this->makeParcel();

        $this->actingAs($this->admin)->get(route('admin.parcels.show', $parcel))
            ->assertOk()
            ->assertSee($parcel->tracking_number)
            ->assertSee('<svg', false)
            ->assertSee('PESTO')
            ->assertSee('Parcel History')
            ->assertSee('Parcel created');
    }

    // Editing

    public function test_editing_before_dispatch_updates_items(): void
    {
        $parcel = $this->makeParcel(['items' => [['product_id' => $this->pesto->id, 'quantity' => 2]]]);

        $this->actingAs($this->admin)->put(route('admin.parcels.update', $parcel), $this->payload([
            'items' => [['product_id' => $this->pesto->id, 'quantity' => 5]],
            'address' => 'New address, Kandy',
        ]))->assertRedirect(route('admin.parcels.show', $parcel));

        $parcel->refresh();
        $this->assertSame(5, $parcel->items->sole()->quantity);
        $this->assertSame('9450.00', $parcel->subtotal);
        $this->assertSame('New address, Kandy', $parcel->delivery_address);
        $this->assertTrue(AuditLog::where('action', 'parcel.updated')->exists());
    }

    public function test_once_dispatched_only_contact_details_can_change(): void
    {
        $parcel = $this->makeParcel();
        $parcel->transitionTo(ParcelStatus::AtWarehouse, $this->admin);
        $parcel->transitionTo(ParcelStatus::Assigned, $this->admin);

        $this->actingAs($this->admin)->put(route('admin.parcels.update', $parcel), [
            'name' => 'Corrected Name',
            'phone' => '0771234567',
            'address' => 'Corrected address',
            'items' => [['product_id' => $this->pesto->id, 'quantity' => 9]],
            'delivery_fee' => '0',
            'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();

        $parcel->refresh();
        $this->assertSame('Corrected Name', $parcel->recipient_name);
        $this->assertSame(1, $parcel->items->sole()->quantity);
        $this->assertSame(PaymentMethod::Cod, $parcel->payment_method);
    }

    public function test_delivered_parcels_cannot_be_edited(): void
    {
        $parcel = $this->makeParcel();
        foreach ([ParcelStatus::AtWarehouse, ParcelStatus::Assigned, ParcelStatus::OutForDelivery, ParcelStatus::Delivered] as $s) {
            $parcel->transitionTo($s, $this->admin);
        }

        $this->actingAs($this->admin)->get(route('admin.parcels.edit', $parcel))->assertRedirect(route('admin.parcels.show', $parcel));
        $this->actingAs($this->admin)->put(route('admin.parcels.update', $parcel), $this->payload(['name' => 'Changed']))->assertSessionHasErrors('status');
        $this->assertNotSame('Changed', $parcel->fresh()->recipient_name);
    }

    // Cancelling

    public function test_cancelling_records_the_reason(): void
    {
        $parcel = $this->makeParcel(['items' => [['product_id' => $this->pesto->id, 'quantity' => 3]]]);

        $this->actingAs($this->admin)->post(route('admin.parcels.cancel', $parcel), ['reason' => 'Customer cancelled order'])
            ->assertRedirect(route('admin.parcels.show', $parcel));

        $this->assertSame(ParcelStatus::Cancelled, $parcel->fresh()->status);
        $this->assertSame('Customer cancelled order', $parcel->statusHistory()->get()->last()->notes);
    }

    public function test_parcel_with_a_delivery_man_or_payment_cannot_be_cancelled(): void
    {
        $assigned = $this->makeParcel();
        $assigned->transitionTo(ParcelStatus::AtWarehouse, $this->admin);
        $assigned->transitionTo(ParcelStatus::Assigned, $this->admin);

        $this->actingAs($this->admin)->post(route('admin.parcels.cancel', $assigned), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->assertSame(ParcelStatus::Assigned, $assigned->fresh()->status);

        $paid = $this->makeParcel();
        Payment::create([
            'parcel_id' => $paid->id, 'amount' => '100.00', 'method' => PaymentMethod::BankTransfer,
            'idempotency_key' => (string) Str::uuid(), 'recorded_by' => $this->admin->id, 'received_at' => now(),
        ]);
        $this->actingAs($this->admin)->post(route('admin.parcels.cancel', $paid), ['reason' => 'x'])->assertSessionHasErrors('reason');
    }

    // Labels and export

    public function test_label_is_4x6_with_barcode_and_marks_the_parcel_printed_once(): void
    {
        $parcel = $this->makeParcel();

        $this->actingAs($this->admin)->get(route('admin.parcels.label', $parcel))
            ->assertOk()
            ->assertSee('size: 4in 6in', false)
            ->assertSee('<svg', false)
            ->assertSee($parcel->tracking_number)
            ->assertSee($parcel->recipient_name)
            ->assertSee('Rs 2,240.00');

        $this->assertSame(ParcelStatus::LabelPrinted, $parcel->fresh()->status);
        $this->assertNotNull($parcel->fresh()->label_printed_at);

        $this->get(route('admin.parcels.label', $parcel))->assertOk();
        $this->assertSame(1, $parcel->statusHistory()->where('to_status', 'label_printed')->count());
    }

    public function test_bulk_labels_print_one_page_per_parcel(): void
    {
        $a = $this->makeParcel();
        $b = $this->makeParcel();

        $this->actingAs($this->admin)->get(route('admin.parcels.labels', ['ids' => [$a->id, $b->id]]))
            ->assertOk()
            ->assertSee('2 labels')
            ->assertSee($a->tracking_number)
            ->assertSee($b->tracking_number);
    }

    public function test_export_matches_filters_and_neutralises_formulas(): void
    {
        $a = $this->makeParcel(['name' => '=HYPERLINK("http://evil")']);
        $b = $this->makeParcel(['name' => 'Ruwan']);
        $b->transitionTo(ParcelStatus::AtWarehouse, $this->admin);

        $csv = $this->actingAs($this->admin)->get(route('admin.parcels.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Tracking Number', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString($b->tracking_number, $csv);

        $filtered = $this->get(route('admin.parcels.export', ['status' => 'at_warehouse']))->streamedContent();
        $this->assertStringContainsString($b->tracking_number, $filtered);
        $this->assertStringNotContainsString($a->tracking_number, $filtered);
    }

    public function test_customer_lookup_returns_known_customer(): void
    {
        Customer::factory()->create(['phone' => '0771234567', 'name' => 'Nimal']);

        $this->actingAs($this->admin)->getJson(route('admin.customers.lookup', ['phone' => '077 123 4567']))
            ->assertOk()->assertJsonPath('customer.name', 'Nimal');
        $this->getJson(route('admin.customers.lookup', ['phone' => '0700000000']))->assertJsonPath('customer', null);
    }

    public function test_dashboard_counts_real_parcels(): void
    {
        $this->makeParcel();
        $this->makeParcel()->transitionTo(ParcelStatus::AtWarehouse, $this->admin);

        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSeeInOrder(['Parcels created', '2'])
            ->assertSeeInOrder(['Parcels waiting to be assigned', '1']);
    }

    // Helpers

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Nimal Perera',
            'phone' => '0771234567',
            'address' => '12 Temple Road',
            'city' => 'Kandy',
            'district' => 'Kandy',
            'items' => [['product_id' => $this->pesto->id, 'quantity' => 1]],
            'delivery_fee' => '350',
            'discount' => '0',
            'payment_method' => 'cod',
        ], $overrides);
    }

    private function makeParcel(array $overrides = []): Parcel
    {
        $this->actingAs($this->admin)->post(route('admin.parcels.store'), $this->payload($overrides))->assertSessionHasNoErrors();

        return Parcel::latest('id')->first();
    }
}

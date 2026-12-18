<?php

namespace Tests\Feature;

use App\Enums\ParcelStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\InvalidParcelTransition;
use App\Models\Parcel;
use App\Models\ParcelStatusHistory;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\TrackingNumberGenerator;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class CourierDomainTest extends TestCase
{
    use RefreshDatabase;

    public function test_tracking_numbers_are_unique_sequential_and_barcode_safe(): void
    {
        $this->travelTo('2026-12-14 09:00:00');
        $generator = app(TrackingNumberGenerator::class);

        $first = $generator->generate();
        $second = $generator->generate();

        $this->assertSame('CAG2612140001', $first);
        $this->assertSame('CAG2612140002', $second);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]+$/', $first);

        $this->travelTo('2026-12-15 09:00:00');
        $this->assertSame('CAG2612150001', $generator->generate());
    }

    public function test_generator_skips_numbers_already_used(): void
    {
        $this->travelTo('2026-12-14 09:00:00');
        Parcel::factory()->create(['tracking_number' => 'CAG2612140001', 'barcode' => 'CAG2612140001']);

        $this->assertSame('CAG2612140002', app(TrackingNumberGenerator::class)->generate());
    }

    public function test_database_rejects_duplicate_tracking_numbers(): void
    {
        $parcel = Parcel::factory()->create();

        $this->expectException(UniqueConstraintViolationException::class);
        Parcel::factory()->create(['tracking_number' => $parcel->tracking_number, 'barcode' => 'OTHER1']);
    }

    public function test_new_parcel_starts_its_history_with_a_created_entry(): void
    {
        $parcel = Parcel::factory()->create();

        $this->assertSame(ParcelStatus::Created, $parcel->fresh()->status);
        $this->assertSame($parcel->tracking_number, $parcel->barcode);
        $this->assertCount(1, $parcel->statusHistory);
        $this->assertSame(ParcelStatus::Created, $parcel->statusHistory->first()->to_status);
    }

    public function test_status_moves_follow_the_lifecycle_and_are_recorded(): void
    {
        $admin = User::factory()->admin()->create();
        $warehouse = Warehouse::factory()->create();
        $parcel = Parcel::factory()->create();

        $parcel->transitionTo(ParcelStatus::AtWarehouse, $admin, ['warehouse_id' => $warehouse->id, 'notes' => 'Received']);
        $parcel->transitionTo(ParcelStatus::Assigned, $admin);
        $parcel->transitionTo(ParcelStatus::OutForDelivery, $admin);
        $parcel->transitionTo(ParcelStatus::ReturnPending, $admin, ['notes' => 'Customer not available']);
        $parcel->transitionTo(ParcelStatus::ReturnedToWarehouse, $admin, ['warehouse_id' => $warehouse->id]);
        $parcel->transitionTo(ParcelStatus::Assigned, $admin);

        $history = $parcel->fresh()->statusHistory;
        $this->assertSame(
            ['created', 'at_warehouse', 'assigned', 'out_for_delivery', 'return_pending', 'returned_to_warehouse', 'assigned'],
            $history->map(fn ($h) => $h->to_status->value)->all()
        );
        $this->assertSame($warehouse->id, $parcel->fresh()->warehouse_id);
        $this->assertSame($admin->id, $history->last()->user_id);
    }

    public function test_a_failed_attempt_does_not_count_as_back_at_the_warehouse(): void
    {
        $parcel = Parcel::factory()->create();
        $parcel->transitionTo(ParcelStatus::AtWarehouse, null);
        $parcel->transitionTo(ParcelStatus::Assigned, null);
        $parcel->transitionTo(ParcelStatus::OutForDelivery, null);

        $this->expectException(InvalidParcelTransition::class);
        $parcel->transitionTo(ParcelStatus::ReturnedToWarehouse, null);
    }

    public function test_delivered_parcels_cannot_change_status(): void
    {
        $parcel = Parcel::factory()->create();
        foreach ([ParcelStatus::AtWarehouse, ParcelStatus::Assigned, ParcelStatus::OutForDelivery, ParcelStatus::Delivered] as $status) {
            $parcel->transitionTo($status, null);
        }

        $this->assertNotNull($parcel->fresh()->delivered_at);
        $this->assertTrue($parcel->status->isFinal());

        $this->expectException(InvalidParcelTransition::class);
        $parcel->transitionTo(ParcelStatus::Assigned, null);
    }

    public function test_status_cannot_be_mass_assigned(): void
    {
        $parcel = Parcel::factory()->create();
        $parcel->update(['status' => 'delivered', 'assigned_to' => 99, 'amount_paid' => '5000.00']);

        $fresh = $parcel->fresh();
        $this->assertSame(ParcelStatus::Created, $fresh->status);
        $this->assertNull($fresh->assigned_to);
        $this->assertSame('0.00', $fresh->amount_paid);
    }

    public function test_status_history_cannot_be_edited_or_deleted(): void
    {
        $entry = Parcel::factory()->create()->statusHistory()->first();

        try {
            $entry->update(['notes' => 'tampered']);
            $this->fail('History update should be blocked.');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        ParcelStatusHistory::find($entry->id)->delete();
    }

    public function test_payment_totals_come_only_from_payment_records(): void
    {
        $dm = User::factory()->create();
        $parcel = Parcel::factory()->create(['total_amount' => '2240.00', 'cod_amount' => '2240.00']);

        $this->assertSame(PaymentStatus::Unpaid, $parcel->fresh()->payment_status);

        $this->pay($parcel, '1000.10', $dm);
        $parcel->syncPaymentTotals();
        $this->assertSame('1000.10', $parcel->amount_paid);
        $this->assertSame(PaymentStatus::PartiallyPaid, $parcel->payment_status);
        $this->assertSame('1239.90', $parcel->balanceDue());

        $this->pay($parcel, '1239.90', $dm);
        $parcel->syncPaymentTotals();
        $this->assertSame('2240.00', $parcel->amount_paid);
        $this->assertSame(PaymentStatus::Paid, $parcel->payment_status);
        $this->assertSame('0.00', $parcel->balanceDue());
    }

    public function test_the_same_payment_cannot_be_recorded_twice(): void
    {
        $dm = User::factory()->create();
        $parcel = Parcel::factory()->create();
        $key = (string) Str::uuid();

        $this->pay($parcel, '100.00', $dm, $key);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->pay($parcel, '100.00', $dm, $key);
    }

    public function test_a_bank_reference_cannot_be_used_twice(): void
    {
        $admin = User::factory()->admin()->create();
        $parcel = Parcel::factory()->create();

        $this->pay($parcel, '100.00', $admin, method: PaymentMethod::BankTransfer, reference: 'BOC-123');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->pay($parcel, '100.00', $admin, method: PaymentMethod::BankTransfer, reference: 'BOC-123');
    }

    public function test_delivery_man_scope_only_returns_their_own_parcels(): void
    {
        [$mine, $theirs] = User::factory()->count(2)->create();
        $a = Parcel::factory()->create();
        $b = Parcel::factory()->create();
        $a->forceFill(['assigned_to' => $mine->id])->save();
        $b->forceFill(['assigned_to' => $theirs->id])->save();

        $this->assertSame([$a->id], Parcel::assignedTo($mine)->pluck('id')->all());
    }

    public function test_seeders_add_real_products_and_can_run_twice(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(1, User::where('role', User::ROLE_ADMIN)->count());
        $this->assertSame(0, User::where('role', User::ROLE_DELIVERY_MAN)->count());
        $this->assertSame(1, Warehouse::count());
        $this->assertSame(2, Product::count());

        $pesto = Product::where('name', 'PESTO')->first();
        $this->assertSame('CAM-01', $pesto->sku);
        $this->assertSame('1890.00', $pesto->price);
        $this->assertTrue($pesto->isSellable());
        $this->assertStringEndsWith('images/products/pesto.jpg', $pesto->image_url);

        $beever = Product::where('name', 'BEEVER')->first();
        $this->assertNull($beever->price);
        $this->assertFalse($beever->isSellable());
    }

    private function pay(Parcel $parcel, string $amount, User $by, ?string $key = null, PaymentMethod $method = PaymentMethod::Cod, ?string $reference = null): Payment
    {
        return Payment::create([
            'parcel_id' => $parcel->id,
            'amount' => $amount,
            'method' => $method,
            'reference' => $reference,
            'idempotency_key' => $key ?? (string) Str::uuid(),
            'collected_by' => $by->id,
            'recorded_by' => $by->id,
            'received_at' => now(),
        ]);
    }
}

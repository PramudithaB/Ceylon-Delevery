<?php

namespace Tests\Feature;

use App\Enums\AttemptOutcome;
use App\Enums\ParcelStatus;
use App\Enums\PaymentMethod;
use App\Enums\SettlementStatus;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\DeliveryAttempt;
use App\Models\DeliveryManSettlement;
use App\Models\Parcel;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    // Sessions and middleware

    public function test_delivery_man_deactivated_mid_session_is_logged_out(): void
    {
        $dm = User::factory()->create();
        $this->actingAs($dm)->get('/delivery/dashboard')->assertOk();

        $dm->forceFill(['is_active' => false])->save();

        $this->get('/delivery/dashboard')
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_deactivated_admin_loses_access_immediately(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin/dashboard')->assertOk();

        $admin->forceFill(['is_active' => false])->save();

        $this->get('/admin/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_rejected_user_is_logged_out_on_next_request(): void
    {
        $dm = User::factory()->create();
        $this->actingAs($dm);
        $dm->forceFill(['status' => User::STATUS_REJECTED])->save();

        $this->get('/profile')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_responses_carry_security_headers(): void
    {
        $this->get('/')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_registration_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/register', $this->registration("rider{$i}@example.com"))->assertRedirect('/login');
        }

        $this->post('/register', $this->registration('rider6@example.com'))->assertStatus(429);
        $this->assertSame(5, User::where('role', User::ROLE_DELIVERY_MAN)->count());
    }

    public function test_registration_cannot_create_an_admin(): void
    {
        $this->post('/register', $this->registration('sneaky@example.com') + [
            'role' => 'admin', 'status' => 'approved', 'is_active' => 1,
        ]);

        $user = User::where('email', 'sneaky@example.com')->firstOrFail();
        $this->assertSame(User::ROLE_DELIVERY_MAN, $user->role);
        $this->assertSame(User::STATUS_PENDING, $user->status);
        $this->assertFalse($user->is_active);
    }

    // Parcels (TEST 8 from the brief, at policy level)

    public function test_delivery_man_can_only_see_parcels_assigned_to_them(): void
    {
        [$mine, $other] = User::factory()->count(2)->create();
        $myParcel = $this->parcelAssignedTo($mine);
        $theirParcel = $this->parcelAssignedTo($other);

        $this->assertTrue($mine->can('view', $myParcel));
        $this->assertTrue($mine->can('deliver', $myParcel));
        $this->assertFalse($mine->can('view', $theirParcel));
        $this->assertFalse($mine->can('deliver', $theirParcel));
    }

    public function test_delivery_man_keeps_read_access_to_parcels_they_attempted(): void
    {
        [$first, $second] = User::factory()->count(2)->create();
        $parcel = $this->parcelAssignedTo($first);
        DeliveryAttempt::create([
            'parcel_id' => $parcel->id, 'delivery_man_id' => $first->id, 'attempt_number' => 1,
            'outcome' => AttemptOutcome::Failed, 'attempted_at' => now(),
        ]);
        $parcel->forceFill(['assigned_to' => $second->id])->save();

        $this->assertTrue($first->can('view', $parcel));
        $this->assertFalse($first->can('deliver', $parcel));
    }

    public function test_delivery_man_cannot_deliver_a_parcel_already_delivered(): void
    {
        $dm = User::factory()->create();
        $parcel = $this->parcelAssignedTo($dm);
        $parcel->transitionTo(ParcelStatus::OutForDelivery, $dm);
        $parcel->transitionTo(ParcelStatus::Delivered, $dm);

        $this->assertFalse($dm->can('deliver', $parcel));
        $this->assertTrue($dm->can('view', $parcel));
    }

    public function test_delivery_man_cannot_manage_parcels(): void
    {
        $dm = User::factory()->create();
        $parcel = $this->parcelAssignedTo($dm);

        foreach (['update', 'delete', 'assign', 'receive', 'printLabel'] as $ability) {
            $this->assertFalse($dm->can($ability, $parcel), "Delivery Man should not be able to {$ability}");
        }
        $this->assertFalse($dm->can('create', Parcel::class));
        $this->assertFalse($dm->can('export', Parcel::class));
    }

    public function test_admin_can_manage_parcels_but_inactive_admin_cannot(): void
    {
        $admin = User::factory()->admin()->create();
        $parcel = Parcel::factory()->create();

        $this->assertTrue($admin->can('create', Parcel::class));
        $this->assertTrue($admin->can('assign', $parcel));
        $this->assertTrue($admin->can('view', $parcel));

        $admin->forceFill(['is_active' => false])->save();
        $this->assertFalse($admin->can('view', $parcel));
    }

    public function test_admin_only_records_are_closed_to_delivery_men(): void
    {
        $dm = User::factory()->create();
        $admin = User::factory()->admin()->create();

        foreach ([Customer::class, Product::class] as $model) {
            $this->assertFalse($dm->can('viewAny', $model));
            $this->assertFalse($dm->can('create', $model));
            $this->assertTrue($admin->can('viewAny', $model));
            $this->assertTrue($admin->can('create', $model));
        }
        $this->assertFalse($dm->can('viewAny', AuditLog::class));
        $this->assertTrue($admin->can('viewAny', AuditLog::class));
    }

    // Payments and settlements

    public function test_delivery_man_records_payment_only_for_their_parcel_out_for_delivery(): void
    {
        [$dm, $other] = User::factory()->count(2)->create();
        $parcel = $this->parcelAssignedTo($dm);

        $this->assertFalse($dm->can('create', [Payment::class, $parcel]), 'Not out for delivery yet');

        $parcel->transitionTo(ParcelStatus::OutForDelivery, $dm);
        $this->assertTrue($dm->can('create', [Payment::class, $parcel]));
        $this->assertFalse($other->can('create', [Payment::class, $parcel]));
    }

    public function test_payments_cannot_be_changed_by_delivery_men_or_after_settlement(): void
    {
        $dm = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $payment = $this->payment($dm);

        $this->assertFalse($dm->can('update', $payment));
        $this->assertFalse($dm->can('delete', $payment));
        $this->assertTrue($admin->can('update', $payment));

        $settlement = $this->settlement($dm);
        $payment->forceFill(['settlement_id' => $settlement->id])->save();

        $this->assertFalse($admin->can('update', $payment->fresh()));
        $this->assertFalse($admin->can('delete', $payment->fresh()));
    }

    public function test_delivery_man_sees_only_their_own_payments_and_settlements(): void
    {
        [$dm, $other] = User::factory()->count(2)->create();
        $payment = $this->payment($dm);
        $settlement = $this->settlement($dm);

        $this->assertTrue($dm->can('view', $payment));
        $this->assertFalse($other->can('view', $payment));
        $this->assertTrue($dm->can('view', $settlement));
        $this->assertFalse($other->can('view', $settlement));
    }

    public function test_only_admin_verifies_settlements_and_only_delivery_men_submit(): void
    {
        $dm = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $settlement = $this->settlement($dm);

        $this->assertFalse($dm->can('verify', $settlement));
        $this->assertFalse($dm->can('settle', $settlement));
        $this->assertTrue($admin->can('verify', $settlement));
        $this->assertTrue($admin->can('settle', $settlement));

        $this->assertTrue($dm->can('create', DeliveryManSettlement::class));
        $this->assertFalse($admin->can('create', DeliveryManSettlement::class));

        $this->assertTrue($dm->can('cancel', $settlement));
        $settlement->forceFill(['status' => SettlementStatus::Verified])->save();
        $this->assertFalse($dm->can('cancel', $settlement));
    }

    // Account management and audit

    public function test_admin_cannot_deactivate_or_reject_themselves(): void
    {
        $admin = User::factory()->admin()->create();
        $dm = User::factory()->pending()->create();

        $this->assertFalse($admin->can('deactivate', $admin));
        $this->assertTrue($admin->can('deactivate', $dm));
        $this->assertFalse($dm->can('deactivate', $dm));
    }

    public function test_approval_is_recorded_with_who_and_when(): void
    {
        $admin = User::factory()->admin()->create();
        $dm = User::factory()->pending()->create();

        $this->actingAs($admin)->post(route('admin.delivery-men.approve', $dm))->assertRedirect();

        $dm->refresh();
        $this->assertTrue($dm->isApproved());
        $this->assertSame($admin->id, $dm->approved_by);
        $this->assertNotNull($dm->approved_at);

        $log = AuditLog::where('action', 'delivery_man.approved')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame($dm->id, $log->auditable_id);
        $this->assertSame('approved', $log->new_values['status']);
        $this->assertSame('pending', $log->old_values['status']);
    }

    public function test_logins_and_failed_logins_are_audited_without_passwords(): void
    {
        $admin = User::factory()->admin()->create();

        $this->post('/login', ['email' => $admin->email, 'password' => 'wrong-password']);
        $this->post('/login', ['email' => $admin->email, 'password' => 'password']);

        $failed = AuditLog::where('action', 'auth.failed')->firstOrFail();
        $this->assertSame($admin->email, $failed->new_values['email']);
        $this->assertStringNotContainsString('wrong-password', json_encode($failed->toArray()));
        $this->assertTrue(AuditLog::where('action', 'auth.login')->where('user_id', $admin->id)->exists());
    }

    public function test_audit_logs_cannot_be_altered(): void
    {
        $log = app(AuditLogger::class)->log('test.action');

        $this->expectException(\LogicException::class);
        $log->update(['action' => 'changed']);
    }

    // Helpers

    private function parcelAssignedTo(User $dm): Parcel
    {
        $parcel = Parcel::factory()->create();
        $parcel->transitionTo(ParcelStatus::AtWarehouse, null);
        $parcel->transitionTo(ParcelStatus::Assigned, null);
        $parcel->forceFill(['assigned_to' => $dm->id])->save();

        return $parcel;
    }

    private function payment(User $dm): Payment
    {
        return Payment::create([
            'parcel_id' => Parcel::factory()->create()->id,
            'amount' => '500.00',
            'method' => PaymentMethod::Cod,
            'idempotency_key' => (string) Str::uuid(),
            'collected_by' => $dm->id,
            'recorded_by' => $dm->id,
            'received_at' => now(),
        ]);
    }

    private function settlement(User $dm): DeliveryManSettlement
    {
        return DeliveryManSettlement::create([
            'reference' => 'STL-'.Str::upper(Str::random(6)),
            'delivery_man_id' => $dm->id,
            'expected_amount' => '500.00',
            'declared_amount' => '500.00',
            'status' => SettlementStatus::Submitted,
            'submitted_at' => now(),
        ]);
    }

    private function registration(string $email): array
    {
        return [
            'name' => 'Test Rider',
            'email' => $email,
            'phone' => '0771234567',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ];
    }
}

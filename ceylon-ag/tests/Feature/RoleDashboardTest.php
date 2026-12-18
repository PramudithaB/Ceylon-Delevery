<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_is_redirected_to_admin_dashboard_after_login(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->post('/login', [
            'email' => $admin->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('admin.dashboard', absolute: false));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_delivery_man_is_redirected_to_delivery_dashboard_after_login(): void
    {
        $deliveryMan = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $deliveryMan->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('delivery.dashboard', absolute: false));
        $this->assertAuthenticatedAs($deliveryMan);
    }

    public function test_admin_can_access_admin_dashboard_but_not_delivery_dashboard(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin/dashboard')->assertOk();
        $this->actingAs($admin)->get('/delivery/dashboard')->assertForbidden();
    }

    public function test_delivery_man_can_access_delivery_dashboard_but_not_admin_dashboard(): void
    {
        $deliveryMan = User::factory()->create();

        $this->actingAs($deliveryMan)->get('/delivery/dashboard')->assertOk();
        $this->actingAs($deliveryMan)->get('/admin/dashboard')->assertForbidden();
    }

    public function test_public_registration_is_available_but_only_delivery_man_is_created(): void
    {
        $this->get('/register')->assertOk();

        $response = $this->post('/register', [
            'name' => 'Public User',
            'email' => 'public@example.com',
            'phone' => '0771234567',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
            'role' => 'admin',
        ]);

        $response->assertRedirect(route('login', absolute: false));

        $user = User::where('email', 'public@example.com')->firstOrFail();
        $this->assertSame(User::ROLE_DELIVERY_MAN, $user->role);
    }

    public function test_admin_can_approve_pending_delivery_man(): void
    {
        $admin = User::factory()->admin()->create();
        $pending = User::factory()->create([
            'status' => User::STATUS_PENDING,
            'is_active' => false,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.delivery-men.approve', $pending))
            ->assertRedirect();

        $pending->refresh();
        $this->assertSame(User::STATUS_APPROVED, $pending->status);
        $this->assertTrue($pending->is_active);
    }

    public function test_delivery_man_cannot_approve_registration(): void
    {
        $deliveryMan = User::factory()->create();
        $pending = User::factory()->create([
            'status' => User::STATUS_PENDING,
            'is_active' => false,
        ]);

        $this->actingAs($deliveryMan)
            ->post(route('admin.delivery-men.approve', $pending))
            ->assertForbidden();

        $pending->refresh();
        $this->assertSame(User::STATUS_PENDING, $pending->status);
    }
}

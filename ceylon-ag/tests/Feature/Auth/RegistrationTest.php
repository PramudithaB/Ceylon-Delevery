<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_is_public(): void
    {
        $this->get('/register')->assertOk()->assertSee('Create an Account')->assertDontSee('name="role"', false);
    }

    public function test_registration_creates_a_pending_account_without_a_role(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test Delivery',
            'email' => 'delivery@example.com',
            'phone' => '+94 77 123 4567',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
        ]);

        $response->assertRedirect(route('login', absolute: false));

        $user = User::where('email', 'delivery@example.com')->firstOrFail();

        $this->assertSame(User::ROLE_PENDING, $user->role);
        $this->assertSame(User::STATUS_PENDING, $user->status);
        $this->assertFalse($user->is_active);
        $this->assertTrue(Hash::check('StrongPass123', $user->password));
        $this->assertGuest();
    }

    public function test_pending_user_cannot_log_in(): void
    {
        $user = User::factory()->create([
            'status' => User::STATUS_PENDING,
            'is_active' => false,
            'password' => Hash::make('StrongPass123'),
        ]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'StrongPass123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }
}

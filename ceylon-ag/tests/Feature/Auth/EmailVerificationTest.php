<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_verification_route_is_not_public(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/verify-email')->assertNotFound();
    }

    public function test_email_verification_signed_route_is_not_available(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/verify-email/'.$user->id.'/invalid')->assertNotFound();
    }
}

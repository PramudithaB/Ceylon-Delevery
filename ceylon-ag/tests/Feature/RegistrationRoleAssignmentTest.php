<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\Riders\RiderAssignmentService;
use App\Services\Users\UserRoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

/** Public registration → "Pending role assignment" → an Admin chooses Admin or Delivery Man. */
class RegistrationRoleAssignmentTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['name' => 'Asha Admin']);
    }

    private function register(string $email, array $extra = []): User
    {
        $this->signOut();
        $this->post(route('register'), ['name' => 'New '.strtok($email, '@'), 'email' => $email, 'phone' => '0771234567',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123'] + $extra)->assertRedirect(route('login'));
        $this->assertGuest();

        return User::where('email', $email)->sole();
    }

    private function signOut(): void
    {
        $this->app['auth']->guard('web')->logout();
        $this->app['auth']->forgetGuards();
    }

    private function login(User $user): TestResponse
    {
        $this->signOut();

        return $this->post(route('login'), ['email' => $user->email, 'password' => 'Secret123']);
    }

    private function assign(User $user, string $role, ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->admin)->from(route('admin.users.index'))->post(route('admin.users.assign-role', $user), ['role' => $role]);
    }

    private function assertNoAccess(User $user): void
    {
        $this->login($user)->assertSessionHasErrors('email');
        $this->assertGuest();
        foreach (['admin.dashboard', 'delivery.dashboard'] as $page) {
            $this->actingAs($user)->get(route($page))->assertRedirect(route('login'));
        }
        $this->signOut();
    }

    public function test_a_registration_waits_for_a_role_and_becomes_admin(): void
    {
        $user = $this->register('kamal@example.test');
        $this->assertSame(['pending', 'pending', false], [$user->role, $user->status, $user->is_active]);

        // Shown to the Admin on the dashboard and at the top of User Management.
        foreach (['admin.dashboard', 'admin.users.index'] as $page) {
            $this->actingAs($this->admin)->get(route($page))->assertOk()
                ->assertSeeInOrder(['Pending user registrations', 'New kamal', 'Pending role assignment'])
                ->assertSee(route('admin.users.assign-role', $user), false);
        }
        $this->get(route('admin.riders.index'))->assertDontSee('New kamal');
        $this->assertNoAccess($user);

        $this->assign($user, 'admin')->assertRedirect(route('admin.users.index'))->assertSessionHas('status', 'New kamal is now an Admin and can log in.');
        $user->refresh();
        $this->assertSame(['admin', 'approved', true, $this->admin->id], [$user->role, $user->status, $user->is_active, $user->approved_by]);
        $this->assertCount(0, $this->get(route('admin.users.index'))->viewData('waiting'));
        $this->assertTrue($this->get(route('admin.users.index', ['role' => 'admin']))->viewData('users')->contains($user));

        $this->login($user)->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.users.index'))->assertOk();
        $this->get(route('delivery.dashboard'))->assertForbidden();

        // Never a rider.
        $this->enterOrders(1, $this->admin);
        $unit = StockUnit::sole();
        $this->postJson(route('admin.warehouse.ship'), ['code' => $unit->barcode, 'rider_id' => $user->id])->assertUnprocessable()->assertJsonValidationErrors('rider_id');
        $this->assertFalse(RiderAssignmentService::assignableRiders()->pluck('id')->contains($user->id));
    }

    public function test_a_delivery_man_still_needs_approval_after_the_role(): void
    {
        $user = $this->register('nimal@example.test');
        $this->assign($user, 'delivery_man')->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertSame(['delivery_man', 'pending', false], [$user->role, $user->status, $user->is_active]);

        $page = $this->get(route('admin.users.index', ['status' => 'pending']));
        $this->assertCount(0, $page->viewData('waiting'));
        $this->assertSame([$user->id], $page->viewData('users')->pluck('id')->all());
        $this->assertNoAccess($user);
        $this->assertFalse(RiderAssignmentService::isAssignable($user));

        $this->actingAs($this->admin)->post(route('admin.delivery-men.approve', $user))->assertSessionHasNoErrors();
        $this->login($user)->assertRedirect(route('delivery.dashboard'));
        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->assertTrue(RiderAssignmentService::isAssignable($user->fresh()));
    }

    public function test_registration_requests_cannot_choose_a_role(): void
    {
        foreach (['admin', 'delivery_man'] as $role) {
            $user = $this->register("sly-{$role}@example.test", ['role' => $role, 'status' => 'approved', 'is_active' => 1, 'approved_by' => $this->admin->id]);
            $this->assertSame(['pending', 'pending', false, null], [$user->role, $user->status, $user->is_active, $user->approved_by]);
        }
    }

    public function test_only_an_active_admin_assigns_and_only_once(): void
    {
        $user = User::factory()->awaitingRole()->create();

        $this->post(route('admin.users.assign-role', $user), ['role' => 'admin'])->assertRedirect(route('login'));
        $this->assign($user, 'admin', $this->rider())->assertForbidden();
        $this->assign($user, 'admin', $user)->assertRedirect(route('login'));
        $this->assign($user, 'admin', User::factory()->admin()->create(['is_active' => false]))->assertRedirect(route('login'));
        foreach (['', 'pending', 'superadmin'] as $role) {
            $this->assign($user, $role)->assertSessionHasErrors('role');
        }
        // No way around through the other actions either.
        $this->actingAs($this->admin)->post(route('admin.delivery-men.approve', $user))->assertNotFound();
        $this->post(route('admin.riders.activate', $user))->assertNotFound();
        $this->patch(route('admin.users.role', $user), ['role' => 'admin'])->assertSessionHasErrors('role');
        $this->assertSame('pending', $user->fresh()->role);

        // A second Admin with the old page open can't undo the first one's choice.
        $this->assign($user, 'admin')->assertSessionHasNoErrors();
        $this->assign($user, 'delivery_man')->assertSessionHasErrors('role');
        $this->assertSame('admin', $user->fresh()->role);
        $this->assertSame(1, AuditLog::where('action', UserRoleService::ASSIGNED)->count());
    }

    public function test_the_assignment_is_recorded(): void
    {
        $this->travelTo('2026-12-25 06:00:00');
        $user = User::factory()->awaitingRole()->create(['name' => 'Kamal New']);
        $this->assign($user, 'delivery_man');

        $log = AuditLog::where('action', UserRoleService::ASSIGNED)->sole();
        $this->assertSame([$this->admin->id, $user->id, 'pending', 'delivery_man', '2026-12-25 06:00:00'],
            [$log->user_id, $log->auditable_id, $log->old_values['role'], $log->new_values['role'], $log->created_at->toDateTimeString()]);
        $this->get(route('admin.users.index'))->assertSeeInOrder(['Role change history', '25 Dec 2026, 11:30 AM', 'Kamal New', 'Pending', 'Delivery Man', 'Asha Admin']);

        // A rider account made by mistake can still be deleted, as before.
        $this->delete(route('admin.riders.destroy', $user), ['confirm' => $user->email]);
        $this->assertModelMissing($user);
    }

    public function test_a_registration_can_be_rejected(): void
    {
        $user = User::factory()->awaitingRole()->create();
        $this->actingAs($this->admin)->post(route('admin.delivery-men.reject', $user))->assertSessionHasNoErrors();

        $this->assertSame(['pending', 'rejected', false], [$user->fresh()->role, $user->fresh()->status, $user->fresh()->is_active]);
        $this->assertCount(0, $this->get(route('admin.users.index'))->viewData('waiting'));
        $this->actingAs($this->rider())->post(route('admin.delivery-men.reject', $user))->assertForbidden();
    }

    public function test_the_filters(): void
    {
        $new = User::factory()->awaitingRole()->create();
        $approval = User::factory()->pending()->create();
        $active = $this->rider();
        $inactive = User::factory()->create(['is_active' => false]);
        $ids = fn (array $q) => $this->actingAs($this->admin)->get(route('admin.users.index', $q))->assertOk()->viewData('users')->pluck('id')->sort()->values()->all();

        $this->assertSame([$this->admin->id, $new->id, $approval->id, $active->id, $inactive->id], $ids([]));
        $this->assertSame([$new->id], $ids(['role' => 'pending']));
        $this->assertSame([$this->admin->id], $ids(['role' => 'admin']));
        $this->assertSame([$approval->id, $active->id, $inactive->id], $ids(['role' => 'delivery_man']));
        $this->assertSame([$this->admin->id, $active->id], $ids(['status' => 'active']));
        $this->assertSame([$inactive->id], $ids(['status' => 'inactive']));
        $this->assertSame([$approval->id], $ids(['status' => 'pending']));
    }
}

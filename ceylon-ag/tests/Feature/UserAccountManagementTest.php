<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Riders\RiderAssignmentService;
use App\Services\Users\UserAccountService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

/** An Admin creates, views, edits, deactivates and deletes accounts on User Management. */
class UserAccountManagementTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['name' => 'Asha Admin']);
    }

    private function form(array $extra = []): array
    {
        return [...['name' => 'Nuwan New', 'email' => 'nuwan@example.test', 'phone' => '0771234567', 'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'role' => 'admin'], ...$extra];
    }

    private function create(array $extra = [], ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->admin)->from(route('admin.users.create'))->post(route('admin.users.store'), $this->form($extra));
    }

    private function login(User $user): TestResponse
    {
        $this->app['auth']->guard('web')->logout();
        $this->app['auth']->forgetGuards();

        return $this->post(route('login'), ['email' => $user->email, 'password' => 'Secret123']);
    }

    public function test_an_admin_creates_an_admin(): void
    {
        $this->actingAs($this->admin)->get(route('admin.users.index'))->assertSee(route('admin.users.create'), false);
        $this->get(route('admin.users.create'))->assertOk()->assertSeeInOrder(['Full name', 'Email address', 'Phone number', 'Password', 'Confirm password', 'Role', 'Admin', 'Delivery Man']);

        $this->create(['email' => 'Nuwan@Example.test'])->assertRedirect(route('admin.users.index'))->assertSessionHas('status');
        $user = User::where('email', 'nuwan@example.test')->sole();
        $this->assertSame(['admin', 'approved', true, $this->admin->id], [$user->role, $user->status, $user->is_active, $user->approved_by]);
        $this->assertNotSame('Secret123', $user->password);
        $this->assertTrue(Hash::check('Secret123', $user->password));

        $log = AuditLog::where('action', 'user.created')->sole();
        $this->assertSame([$this->admin->id, 'admin'], [$log->user_id, $log->new_values['role']]);
        $this->assertStringNotContainsString('assword', json_encode($log->new_values));

        $this->assertTrue($this->get(route('admin.users.index'))->assertSee('Nuwan New')->viewData('users')->first()->is($user), 'The newest user is on top');
        $this->assertFalse(RiderAssignmentService::assignableRiders()->pluck('id')->contains($user->id));
        $this->login($user)->assertRedirect(route('admin.dashboard'));
    }

    public function test_an_admin_creates_a_delivery_man_who_follows_approval(): void
    {
        $this->create(['role' => 'delivery_man'])->assertSessionHasNoErrors();
        $user = User::where('email', 'nuwan@example.test')->sole();
        $this->assertSame(['delivery_man', 'pending', false, null], [$user->role, $user->status, $user->is_active, $user->approved_by]);
        $this->get(route('admin.users.index'))->assertSee('Nuwan New');
        $this->login($user)->assertSessionHasErrors('email');
        $this->assertFalse(RiderAssignmentService::isAssignable($user));

        $this->create(['role' => 'delivery_man', 'email' => 'ready@example.test', 'approve' => 1])->assertSessionHasNoErrors();
        $ready = User::where('email', 'ready@example.test')->sole();
        $this->assertSame(['approved', true, $this->admin->id], [$ready->status, $ready->is_active, $ready->approved_by]);
        $this->assertTrue(RiderAssignmentService::isAssignable($ready));
        $this->login($ready)->assertRedirect(route('delivery.dashboard'));
        $this->get(route('admin.users.create'))->assertForbidden();
    }

    public function test_the_form_is_validated_on_the_server(): void
    {
        foreach ([['name' => ''], ['email' => 'nope'], ['email' => strtoupper($this->admin->email)], ['phone' => 'abc'], ['password' => 'short', 'password_confirmation' => 'short'],
            ['password_confirmation' => 'Different1'], ['role' => ''], ['role' => 'pending'], ['role' => 'superadmin']] as $bad) {
            $this->create($bad)->assertRedirect(route('admin.users.create'))->assertSessionHasErrors(str_replace('_confirmation', '', array_key_first($bad)));
        }
        $this->assertSame(1, User::count());
    }

    public function test_nobody_else_can_reach_any_action(): void
    {
        $target = User::factory()->create();
        $calls = [['get', 'index', []], ['get', 'create', []], ['post', 'store', $this->form()], ['get', 'show', []], ['get', 'edit', []], ['put', 'update', ['name' => 'X', 'email' => 'x@example.test']],
            ['post', 'activate', []], ['post', 'deactivate', []], ['delete', 'destroy', ['confirm' => $target->email]]];
        $url = fn (string $name) => route("admin.users.{$name}", in_array($name, ['index', 'create', 'store'], true) ? [] : $target);

        foreach ($calls as [$method, $name, $data]) {
            $this->call($method, $url($name), $data)->assertRedirect(route('login'));
        }
        $this->actingAs($this->rider());
        foreach ($calls as [$method, $name, $data]) {
            $this->call($method, $url($name), $data)->assertForbidden();
        }
        $this->assertSame([$target->name, true], [$target->fresh()->name, $target->fresh()->is_active]);
        $this->assertDatabaseMissing('users', ['email' => 'nuwan@example.test']);
    }

    public function test_view_and_edit(): void
    {
        $user = User::factory()->admin()->create(['name' => 'Old Name']);
        $this->actingAs($this->admin)->get(route('admin.users.show', $user))->assertOk()->assertSeeInOrder(['Old Name', 'User ID', $user->email, 'Role change history']);
        $this->get(route('admin.users.show', User::factory()->awaitingRole()->create()))->assertOk()->assertSee('Assign role');
        $this->get(route('admin.users.edit', $user))->assertOk()->assertSee('Old Name');

        $this->put(route('admin.users.update', $user), ['name' => 'New Name', 'email' => $this->admin->email])->assertSessionHasErrors('email');
        $this->put(route('admin.users.update', $user), ['name' => 'New Name', 'email' => 'new@example.test', 'phone' => '0770000000',
            'role' => 'delivery_man', 'status' => 'rejected', 'is_active' => 0, 'password' => 'Hacked123'])->assertRedirect(route('admin.users.show', $user));
        $user->refresh();
        $this->assertSame(['New Name', 'new@example.test', 'admin', 'approved', true], [$user->name, $user->email, $user->role, $user->status, $user->is_active]);
        $this->assertTrue(Hash::check('password', $user->password));
        $this->assertSame('Old Name', AuditLog::where('action', 'user.updated')->sole()->old_values['name']);
    }

    public function test_activate_and_deactivate(): void
    {
        $other = User::factory()->admin()->create();
        $rider = $this->rider();
        $this->shipOrders(1, $this->admin, $rider);
        $this->actingAs($this->admin);

        $this->post(route('admin.users.deactivate', $rider))->assertSessionHas('status', fn ($s) => str_contains($s, '1 parcel still out'));
        $this->assertFalse(RiderAssignmentService::isAssignable($rider->fresh()));
        $this->post(route('admin.users.deactivate', $other))->assertSessionHasNoErrors();
        $this->assertFalse($other->fresh()->is_active);
        $this->post(route('admin.users.activate', $other))->assertSessionHasNoErrors();
        $this->assertTrue($other->fresh()->is_active);

        // Activating never replaces approval or a role.
        foreach ([User::factory()->pending()->create(), User::factory()->awaitingRole()->create()] as $user) {
            $this->post(route('admin.users.activate', $user))->assertSessionHasErrors('user');
            $this->assertFalse($user->fresh()->is_active);
        }
        $this->post(route('admin.users.deactivate', $this->admin))->assertForbidden();
    }

    public function test_the_last_active_admin_cannot_be_removed(): void
    {
        $other = User::factory()->admin()->create();
        $this->actingAs($this->admin)->delete(route('admin.users.destroy', $this->admin), ['confirm' => $this->admin->email])->assertForbidden();

        // Two Admins removing each other: the second is no longer an active Admin when it runs.
        $this->post(route('admin.users.deactivate', $other));
        foreach (['setActive' => [$this->admin, false, $other], 'delete' => [$this->admin, $other]] as $method => $args) {
            try {
                app(UserAccountService::class)->$method(...$args);
                $this->fail("{$method} ran for a deactivated Admin.");
            } catch (AuthorizationException) {
            }
        }
        $this->assertSame(1, User::where('role', 'admin')->active()->count());
    }

    public function test_delete_only_when_nothing_refers_to_the_account(): void
    {
        $this->actingAs($this->admin);
        $delete = fn (User $u, ?string $confirm = null) => $this->delete(route('admin.users.destroy', $u), ['confirm' => $confirm ?? $u->email]);

        foreach ([User::factory()->admin()->create(), User::factory()->create(), User::factory()->awaitingRole()->create()] as $unused) {
            AuditLog::create(['user_id' => $unused->id, 'action' => 'auth.login']);
            $delete($unused, 'wrong@example.test')->assertSessionHasErrors('confirm');
            $delete($unused)->assertRedirect(route('admin.users.index'))->assertSessionHasNoErrors();
            $this->assertModelMissing($unused);
        }
        $this->assertSame(3, AuditLog::where('action', 'user.deleted')->count());

        // Parcels handled as a rider, orders entered as an Admin, and approving someone all count.
        $worker = User::factory()->admin()->create();
        $rider = $this->rider();
        $this->shipOrders(1, $worker, $rider);
        $approver = User::factory()->admin()->create();
        User::factory()->create()->forceFill(['approved_by' => $approver->id])->save();
        $acted = User::factory()->admin()->create();
        AuditLog::create(['user_id' => $acted->id, 'action' => 'user.updated']);
        $this->actingAs($this->admin);
        foreach ([$worker, $rider, $approver, $acted] as $user) {
            $delete($user)->assertSessionHasErrors('user');
            $this->assertModelExists($user);
        }
    }
}

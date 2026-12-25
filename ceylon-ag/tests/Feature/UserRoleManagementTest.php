<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CodCollection;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\Riders\RiderAssignmentService;
use App\Services\Users\UserRoleService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

/** Admins change roles between Admin and Delivery Man; nobody else can, by any route. */
class UserRoleManagementTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-25 06:00:00'); // 11:30 AM in Sri Lanka
        $this->admin = User::factory()->admin()->create(['name' => 'Asha Admin', 'created_at' => '2026-11-01 04:00:00']);
    }

    private function change(User $target, string $role, ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->admin)->from(route('admin.users.index'))->patch(route('admin.users.role', $target), ['role' => $role]);
    }

    private function login(User $user): TestResponse
    {
        $this->app['auth']->guard('web')->logout();
        $this->app['auth']->forgetGuards();

        return $this->post(route('login'), ['email' => $user->email, 'password' => 'password']);
    }

    public function test_a_delivery_man_becomes_admin_with_admin_access(): void
    {
        $rider = $this->rider();
        $token = $rider->remember_token;
        DB::table('sessions')->insert(['id' => 'open-on-phone', 'user_id' => $rider->id, 'payload' => '', 'last_activity' => time()]);

        $this->change($rider, 'admin')->assertRedirect(route('admin.users.index'))->assertSessionHas('status');

        $rider->refresh();
        $this->assertSame(['admin', 'approved', true], [$rider->role, $rider->status, $rider->is_active]);
        $this->assertDatabaseMissing('sessions', ['id' => 'open-on-phone']);
        $this->assertNotSame($token, $rider->remember_token, 'A "remember me" cookie no longer signs in');

        $this->login($rider)->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.dashboard'))->assertOk()->assertSee(route('admin.users.index'), false);
        $this->get(route('admin.finance.index'))->assertOk();
        $this->get(route('delivery.dashboard'))->assertForbidden();
    }

    public function test_an_admin_becomes_a_delivery_man_only_after_approval(): void
    {
        $other = User::factory()->admin()->create(['name' => 'Bimal Boss']);
        $this->actingAs($other)->get(route('admin.dashboard'))->assertOk();

        $this->change($other, 'delivery_man')->assertSessionHasNoErrors();
        $other->refresh();
        $this->assertSame(['delivery_man', 'pending', false, null], [$other->role, $other->status, $other->is_active, $other->approved_at]);

        // An open session loses access on its next request, and there is no way back in yet.
        $this->actingAs($other)->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->login($other)->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertFalse(RiderAssignmentService::isAssignable($other));

        // The existing approval step, then rider pages only.
        $this->actingAs($this->admin)->post(route('admin.delivery-men.approve', $other))->assertSessionHasNoErrors();
        $this->login($other->fresh())->assertRedirect(route('delivery.dashboard'));
        $this->get(route('delivery.dashboard'))->assertOk()->assertDontSee(route('admin.users.index'), false);
        foreach (['admin.dashboard', 'admin.users.index', 'admin.finance.index', 'admin.riders.index', 'admin.parcels.index', 'admin.warehouse.index'] as $page) {
            $this->get(route($page))->assertForbidden();
        }
        $this->assertTrue(RiderAssignmentService::isAssignable($other->fresh()));
    }

    public function test_unapproved_accounts_cannot_be_given_parcels_or_skip_approval_by_changing_role(): void
    {
        $this->enterOrders(1, $this->admin);
        $unit = StockUnit::sole();
        $exAdmin = User::factory()->admin()->create();
        $this->change($exAdmin, 'delivery_man');
        $pending = User::factory()->pending()->create();

        foreach ([$exAdmin, $pending] as $user) {
            $this->actingAs($this->admin)->postJson(route('admin.warehouse.ship'), ['code' => $unit->barcode, 'rider_id' => $user->id])
                ->assertUnprocessable()->assertJsonValidationErrors('rider_id');
        }
        $this->assertNull($unit->fresh()->rider_id);

        $blocked = [$pending, User::factory()->create(['is_active' => false]), User::factory()->create(['status' => 'rejected', 'is_active' => false])];
        foreach ($blocked as $user) {
            $this->change($user, 'admin')->assertSessionHasErrors('role');
            $this->assertSame('delivery_man', $user->fresh()->role);
        }
    }

    public function test_a_promoted_rider_leaves_every_rider_list(): void
    {
        $stays = User::factory()->create(['name' => 'Staying Sam']);
        $rider = $this->rider();
        $this->shipOrders(1, $this->admin, $stays);
        $this->change($rider, 'admin')->assertSessionHasNoErrors();
        $this->actingAs($this->admin);

        $this->assertSame([$stays->id], RiderAssignmentService::assignableRiders()->pluck('id')->all());
        foreach (['admin.warehouse.index', 'admin.shipping.index', 'admin.assignments.index', 'admin.reconciliation.index', 'admin.finance.index',
            'admin.finance.collections.index', 'admin.finance.reports', 'admin.riders.index', 'admin.parcels.index'] as $page) {
            $html = $this->get(route($page))->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/<option value="'.$rider->id.'"[^>]*>\s*Ravi Rider/', $html, $page);
        }
    }

    public function test_only_an_active_admin_can_change_roles_by_direct_request(): void
    {
        $target = User::factory()->create();
        $rider = $this->rider();

        $this->patch(route('admin.users.role', $target), ['role' => 'admin'])->assertRedirect(route('login'));
        $this->change($target, 'admin', $rider)->assertForbidden();
        $this->change($rider, 'admin', $rider)->assertForbidden(); // promoting themselves
        $this->actingAs($rider)->get(route('admin.users.index'))->assertForbidden();
        $this->change($target, 'admin', User::factory()->admin()->create(['is_active' => false]))->assertRedirect(route('login'));

        foreach (['superadmin', '', 'Admin'] as $role) {
            $this->change($target, $role)->assertSessionHasErrors('role');
        }
        $this->change($target, 'delivery_man')->assertSessionHasErrors('role'); // no change
        $this->assertSame('delivery_man', $target->fresh()->role);
        $this->assertSame('delivery_man', $rider->fresh()->role);
        $this->assertSame(0, AuditLog::where('action', UserRoleService::ACTION)->count());
    }

    public function test_registration_and_profile_never_accept_a_role(): void
    {
        $this->post(route('register'), ['name' => 'Sly', 'email' => 'sly@example.test', 'phone' => '0771234567', 'password' => 'Secret123', 'password_confirmation' => 'Secret123',
            'role' => 'admin', 'status' => 'approved', 'is_active' => 1]);
        $sly = User::where('email', 'sly@example.test')->sole();
        $this->assertSame(['delivery_man', 'pending', false], [$sly->role, $sly->status, $sly->is_active]);

        $rider = $this->rider();
        $this->actingAs($rider)->patch(route('profile.update'), ['name' => 'Ravi Rider', 'email' => $rider->email, 'role' => 'admin']);
        $this->assertSame('delivery_man', $rider->fresh()->role);
    }

    public function test_own_role_and_the_last_active_admin_are_protected(): void
    {
        $this->change($this->admin, 'delivery_man')->assertForbidden();

        // Two Admins demoting each other: the second one is no longer an Admin when it runs.
        $other = User::factory()->admin()->create();
        $stale = clone $other;
        $this->change($other, 'delivery_man')->assertSessionHasNoErrors();
        try {
            app(UserRoleService::class)->change($this->admin, 'delivery_man', $stale);
            $this->fail('A demoted Admin could still change roles.');
        } catch (AuthorizationException) {
        }
        $this->actingAs($this->admin)->delete(route('admin.riders.destroy', $this->admin), ['confirm' => $this->admin->email])->assertNotFound();
        $this->assertSame(1, User::where('role', 'admin')->active()->count());

        // A former Admin waiting for approval can't be deleted: their work keeps their name.
        $this->delete(route('admin.riders.destroy', $other), ['confirm' => $other->email])->assertSessionHasErrors('riders');
        $this->assertModelExists($other);
    }

    public function test_a_rider_with_open_work_cannot_become_admin_and_their_history_stays(): void
    {
        $rider = $this->rider();
        $unit = $this->shipOrders([$this->orderRow(['cod_amount' => '1500'])], $this->admin, $rider)->sole();
        $this->change($rider, 'admin')->assertSessionHasErrors(['role' => 'Ravi Rider still has work open as a rider: 1 parcel with them (Shipping or Rescheduled). Finish or reassign it first, then make them Admin.']);

        $unit->forceFill(['status' => 'delivered', 'delivered_at' => now()])->save();
        $this->change($rider, 'admin')->assertSessionHasErrors('role'); // COD not recorded

        CodCollection::create(['stock_unit_id' => $unit->id, 'rider_id' => $rider->id, 'expected_amount' => '1500.00', 'collected_amount' => '1500.00', 'difference' => '0.00',
            'payment_method' => 'cash', 'status' => 'collected', 'active_key' => $unit->id, 'recorded_by' => $rider->id, 'collected_at' => now()]);
        $this->change($rider, 'admin')->assertSessionHasErrors('role');
        $this->assertStringContainsString('not settled', session('errors')->first('role'));
        $this->assertSame('delivery_man', $rider->fresh()->role);

        $this->actingAs($this->admin)->post(route('admin.finance.settlements.store'), ['rider_id' => $rider->id, 'amount' => '1500', 'payment_method' => 'cash', 'received_on' => '2026-12-25', 'key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->change($rider, 'admin')->assertSessionHasNoErrors();
        $this->assertTrue($rider->fresh()->isAdmin());

        // Reports and the finance history still show what they delivered; nothing can be recorded there.
        $this->get(route('admin.finance.reports', ['type' => 'riders', 'period' => 'all']))->assertOk()->assertSee('Ravi Rider')->assertSee('1,500.00');
        $this->get(route('admin.finance.riders.show', $rider))->assertOk()->assertSee('1,500.00')->assertDontSee('Record money received')->assertDontSee('Record adjustment');
        $this->assertSame($rider->id, $unit->fresh()->rider_id);
    }

    public function test_every_change_is_recorded_with_who_from_to_and_when(): void
    {
        $rider = $this->rider();
        $this->change($rider, 'admin');
        $this->travel(5)->minutes();
        $this->change($rider, 'delivery_man');

        $rows = AuditLog::where('action', UserRoleService::ACTION)->orderBy('id')->get();
        $this->assertSame([['delivery_man', 'admin'], ['admin', 'delivery_man']], $rows->map(fn ($r) => [$r->old_values['role'], $r->new_values['role']])->all());
        $this->assertSame([$this->admin->id, $this->admin->id], $rows->pluck('user_id')->all());
        $this->assertSame([$rider->id, $rider->id], $rows->pluck('auditable_id')->all());
        $this->assertSame('2026-12-25 06:00:00', $rows[0]->created_at->toDateTimeString());

        $this->get(route('admin.users.index'))->assertOk()
            ->assertSeeInOrder(['Role change history', '25 Dec 2026, 11:35 AM', 'Ravi Rider', 'Admin', 'Delivery Man', 'Asha Admin', '25 Dec 2026, 11:30 AM']);
    }

    public function test_the_page_lists_searches_and_filters_users(): void
    {
        $rider = User::factory()->create(['name' => 'Kasun Perera', 'email' => 'kasun@example.test', 'phone' => '0771112223', 'created_at' => '2026-12-23 18:30:00']); // 24 Dec 00:00 in Sri Lanka
        $pending = User::factory()->pending()->create(['name' => 'Nimal Silva', 'created_at' => '2026-12-10 04:00:00']);
        $ids = fn (array $q) => $this->actingAs($this->admin)->get(route('admin.users.index', $q))->assertOk()->viewData('users')->pluck('id')->sort()->values()->all();

        $this->assertSame([$this->admin->id, $rider->id, $pending->id], $ids([]));
        $this->assertSame([$rider->id], $ids(['q' => 'kasun@']));
        $this->assertSame([$rider->id], $ids(['q' => '0771112223']));
        $this->assertSame([$this->admin->id], $ids(['role' => 'admin']));
        $this->assertSame([$pending->id], $ids(['status' => 'pending']));
        $this->assertSame([$rider->id], $ids(['from' => '2026-12-24', 'to' => '2026-12-24']));
        $this->assertSame([], $ids(['to' => '2026-10-31']));

        $this->get(route('admin.users.index'))->assertSeeInOrder(['Name', 'Email', 'Phone', 'Current role', 'Account', 'Registered', 'Change role'])
            ->assertSee('Kasun Perera')->assertSee('24 Dec 2026')->assertSee('data-confirm="Change Kasun Perera', false)
            ->assertSee('You cannot change your own role')->assertSee('Approve or activate the account first')
            ->assertDontSee(route('admin.users.role', $this->admin), false);
    }
}

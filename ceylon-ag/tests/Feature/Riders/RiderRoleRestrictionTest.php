<?php

namespace Tests\Feature\Riders;

use App\Enums\StockUnitStatus;
use App\Models\RiderAssignment;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\Orders\ShippingService;
use App\Services\Riders\RiderAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

/** Only active, approved accounts with role exactly delivery_man can be given parcels. Never an Admin. */
class RiderRoleRestrictionTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private User $admin;

    private User $otherAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-17 09:00:00');
        $this->admin = User::factory()->admin()->create(['name' => 'Asha Admin']);
        $this->otherAdmin = User::factory()->admin()->create(['name' => 'Bimal Boss']);
    }

    /** @return list<string> option labels inside the select with this id */
    private function selectOptions(string $html, string $selectId): array
    {
        $this->assertMatchesRegularExpression('/<select[^>]*id="'.$selectId.'"/', $html);
        preg_match('/<select[^>]*id="'.$selectId.'"[^>]*>(.*?)<\/select>/s', $html, $m);
        preg_match_all('/<option value="(\d+)"[^>]*>\s*([^<]+?)\s*<\/option>/s', $m[1], $o);

        return array_map(fn ($v, $l) => "{$v}:".trim(explode('·', $l)[0]), $o[1], $o[2]);
    }

    private function wrongUsers(): array
    {
        return [
            'admin (self)' => $this->admin,
            'another admin' => $this->otherAdmin,
            'pending rider' => User::factory()->pending()->create(['name' => 'Pending Pat']),
            'rejected rider' => User::factory()->create(['name' => 'Rejected Rita', 'status' => User::STATUS_REJECTED, 'is_active' => false]),
            'deactivated rider' => User::factory()->create(['name' => 'Off Owen', 'is_active' => false]),
            'admin with odd status' => User::factory()->admin()->create(['name' => 'Approved Admin', 'status' => User::STATUS_APPROVED, 'is_active' => true]),
        ];
    }

    public function test_dropdowns_list_only_active_approved_delivery_men(): void
    {
        $this->wrongUsers();
        $ok = $this->rider();
        $this->shipOrders(1, $this->admin, $ok); // a Shipping parcel so Assign Parcels shows its reassign list

        $html = $this->actingAs($this->admin)->get(route('admin.warehouse.index'))->assertOk()->getContent();
        $this->assertSame(["{$ok->id}:Ravi Rider"], $this->selectOptions($html, 'rider-select'));

        $page = $this->get(route('admin.assignments.index'))->assertOk();
        $this->assertSame(["{$ok->id}:Ravi Rider"], $this->selectOptions($page->getContent(), 'reassign-rider'));
        $this->assertSame([$ok->id], $page->viewData('activeRiders')->pluck('id')->all());
        $this->assertSame([$ok->id], RiderAssignmentService::assignableRiders()->pluck('id')->all());
    }

    public function test_the_warehouse_scan_refuses_any_id_that_is_not_an_active_delivery_man(): void
    {
        $unit = $this->enterOrders(1, $this->admin) ? StockUnit::sole() : null;
        $scan = fn ($riderId) => $this->actingAs($this->admin)->postJson(route('admin.warehouse.ship'), ['code' => $unit->barcode, 'rider_id' => $riderId]);

        foreach ($this->wrongUsers() as $label => $user) {
            $res = $scan($user->id)->assertUnprocessable()->assertJsonValidationErrors('rider_id');
            if ($user->isAdmin()) {
                $this->assertStringContainsString('Admin accounts cannot be assigned as riders', $res->json('errors.rider_id.0'), $label);
            }
        }
        foreach ([999999, 'abc', '1 OR 1=1', null, ''] as $bad) {
            $scan($bad)->assertUnprocessable()->assertJsonValidationErrors('rider_id');
        }

        $this->assertSame(StockUnitStatus::InWarehouse, $unit->fresh()->status);
        $this->assertNull($unit->fresh()->rider_id);
        $this->assertSame(0, RiderAssignment::count());
        $this->assertSame(User::ROLE_ADMIN, $this->admin->fresh()->role, 'Never turned into a rider');

        $scan($this->rider()->id)->assertOk()->assertJsonPath('ok', true);
    }

    public function test_reassignment_refuses_admins_and_inactive_riders(): void
    {
        $unit = $this->shipOrders(1, $this->admin)->first();

        foreach ($this->wrongUsers() as $label => $user) {
            $this->actingAs($this->admin)->post(route('admin.assignments.reassign'), ['units' => [$unit->id], 'rider_id' => $user->id])
                ->assertSessionHasErrors('rider_id');
        }
        $this->post(route('admin.assignments.reassign'), ['units' => [$unit->id], 'rider_id' => 'x'])->assertSessionHasErrors('rider_id');
        $this->assertSame($this->rider()->id, $unit->fresh()->rider_id);
        $this->assertSame(1, RiderAssignment::count());
    }

    public function test_services_refuse_admins_even_when_called_directly(): void
    {
        $this->enterOrders(2, $this->admin);
        [$a, $b] = StockUnit::orderBy('id')->get()->all();

        $this->assertThrows(fn () => app(ShippingService::class)->ship($a->barcode, $this->admin, $this->admin), ValidationException::class);
        $this->assertThrows(fn () => app(RiderAssignmentService::class)->assign($a, $this->otherAdmin, $this->admin, 'warehouse_scan'), ValidationException::class);
        $this->assertThrows(fn () => RiderAssignment::create(['stock_unit_id' => $a->id, 'rider_id' => $this->admin->id, 'assigned_by' => $this->admin->id, 'assigned_at' => now(), 'status_at_assignment' => 'shipping', 'source' => 'reassign']), \DomainException::class);

        // A rider object loaded before the account was deactivated is checked against the database.
        $stale = $this->rider();
        User::whereKey($stale->id)->update(['is_active' => false]);
        $this->assertThrows(fn () => app(ShippingService::class)->ship($b->barcode, $this->admin, $stale), ValidationException::class);

        $this->assertSame(0, RiderAssignment::count());
        $this->assertSame([StockUnitStatus::InWarehouse, StockUnitStatus::InWarehouse], [$a->fresh()->status, $b->fresh()->status]);
    }

    public function test_admin_accounts_cannot_be_managed_or_converted_as_riders(): void
    {
        $this->actingAs($this->admin);
        $this->get(route('admin.riders.show', $this->otherAdmin))->assertNotFound();
        $this->put(route('admin.riders.update', $this->otherAdmin), ['name' => 'X', 'email' => 'x@example.test'])->assertNotFound();
        $this->post(route('admin.riders.deactivate', $this->otherAdmin))->assertNotFound();
        $this->post(route('admin.riders.activate', $this->otherAdmin))->assertNotFound();
        $this->post(route('admin.delivery-men.approve', $this->otherAdmin))->assertNotFound();
        $this->post(route('admin.delivery-men.reject', $this->otherAdmin))->assertNotFound();
        $this->assertSame([User::ROLE_ADMIN, true], [$this->otherAdmin->fresh()->role, (bool) $this->otherAdmin->fresh()->is_active]);
        $this->assertNotContains('Bimal Boss', $this->get(route('admin.riders.index'))->viewData('riders')->pluck('name')->all());

        // A rider's details form can't change a role.
        $this->put(route('admin.riders.update', $this->rider()), ['name' => 'Ravi', 'email' => 'ravi@example.test', 'role' => 'admin']);
        $this->assertSame(User::ROLE_DELIVERY_MAN, $this->rider()->fresh()->role);
    }
}

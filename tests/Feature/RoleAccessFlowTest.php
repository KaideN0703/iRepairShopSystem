<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Part;
use App\Models\RepairTicket;
use App\Models\RolePermission;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAccessFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_administrator_and_dashboard_permissions_are_locked_while_other_role_toggles_take_effect(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('users.permissions.toggle'), [
                'module' => 'Settings',
                'role' => 'Administrator',
            ])
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('error_message');

        $this->assertTrue($admin->hasModuleAccess('Settings'));

        $this->actingAs($admin)
            ->post(route('users.permissions.toggle'), [
                'module' => 'Dashboard',
                'role' => 'Cashier',
            ])
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('error_message');

        $this->assertTrue($cashier->hasModuleAccess('Dashboard'));

        $this->assertFalse($cashier->hasModuleAccess('Parts inventory'));

        $this->actingAs($admin)
            ->post(route('users.permissions.toggle'), [
                'module' => 'Parts inventory',
                'role' => 'Cashier',
            ])
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('status_message');

        $this->assertTrue($cashier->hasModuleAccess('Parts inventory'));
        $this->assertTrue(RolePermission::isAllowed('Parts inventory', 'Cashier'));
    }

    public function test_inventory_staff_sees_tailored_stock_dashboard_and_is_blocked_from_repairs_and_invoices(): void
    {
        $inventory = User::query()->where('email', 'inventory@irepair.com')->firstOrFail();
        $ticket = RepairTicket::query()->firstOrFail();

        $this->actingAs($inventory)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Stock overview')
            ->assertSee('Low stock')
            ->assertDontSee('New repair')
            ->assertDontSee('Income this year')
            ->assertDontSee('Recent activity')
            ->assertDontSee('<div class="grp">Admin</div>', false);

        $this->actingAs($inventory)->get(route('repairs.index'))->assertForbidden();
        $this->actingAs($inventory)->get(route('devices.index'))->assertForbidden();
        $this->actingAs($inventory)->get(route('repairs.show', $ticket))->assertForbidden();
        $this->actingAs($inventory)->get(route('invoices.index'))->assertForbidden();
        $this->actingAs($inventory)->get(route('reports.index'))->assertForbidden();
        $this->actingAs($inventory)->get(route('users.index'))->assertForbidden();

        $this->actingAs($inventory)
            ->post(route('scan.lookup'), [
                'code' => $ticket->ticket_number,
                'mode' => 'lookup',
            ])
            ->assertSessionHas('error_message');
    }

    public function test_technician_cannot_access_invoices_and_sees_bench_only_actions(): void
    {
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $ticket = RepairTicket::query()->where('technician_id', $tech->id)->firstOrFail();
        $invoice = Invoice::query()->firstOrFail();

        $this->actingAs($tech)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Technician workspace')
            ->assertSee('Assigned Repairs')
            ->assertDontSee('Income this year')
            ->assertDontSee('Recent activity')
            ->assertDontSee('<div class="grp">Admin</div>', false);

        $this->actingAs($tech)
            ->get(route('repairs.show', $ticket))
            ->assertOk()
            ->assertDontSee('View invoice');

        $this->actingAs($tech)->get(route('invoices.index'))->assertForbidden();
        $this->actingAs($tech)->get(route('invoices.show', $invoice))->assertForbidden();
        $this->actingAs($tech)->get(route('reports.index'))->assertForbidden();
        $this->actingAs($tech)->get(route('users.index'))->assertForbidden();
    }

    public function test_cashier_cannot_adjust_parts_inventory_via_scan_and_sees_payment_queue_on_dashboard(): void
    {
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();
        $part = Part::query()->firstOrFail();
        $initialQty = $part->stock_quantity;

        $this->actingAs($cashier)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Payment counter')
            ->assertSee('Ready for pickup — payment queue')
            ->assertDontSee('Low stock')
            ->assertDontSee('Income this year')
            ->assertDontSee('<div class="grp">Admin</div>', false);

        $this->actingAs($cashier)->get(route('parts.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('suppliers.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('repairs.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('devices.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('customers.index'))->assertForbidden();

        $this->actingAs($cashier)
            ->post(route('scan.lookup'), [
                'code' => $part->code,
                'mode' => 'in',
                'qty' => 5,
            ])
            ->assertSessionHas('error_message');

        $this->assertSame($initialQty, $part->fresh()->stock_quantity);
    }

    public function test_technician_account_creation_is_unified_under_users_and_roles_and_update_guards_role(): void
    {
        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();

        $this->actingAs($manager)
            ->get(route('technicians.index'))
            ->assertOk()
            ->assertDontSee('Add technician');

        $this->actingAs($manager)
            ->post(route('technicians.store'), [
                'name' => 'Unauthorized Tech',
            ])
            ->assertForbidden();

        // Manager is read-only and cannot edit technician profiles
        $this->actingAs($manager)
            ->patch(route('technicians.update', $admin), [
                'specialty' => 'Hijacked',
            ])
            ->assertForbidden();

        // Administrator trying to update a non-Technician via technicians.update gets 404
        $this->actingAs($admin)
            ->patch(route('technicians.update', $admin), [
                'specialty' => 'Not a tech',
            ])
            ->assertNotFound();

        $this->actingAs($admin)
            ->get(route('technicians.index'))
            ->assertOk()
            ->assertSee(route('users.index', ['add' => 'Technician']), false);
    }
}

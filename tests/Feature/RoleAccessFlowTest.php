<?php

namespace Tests\Feature;

use App\Models\Customer;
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

    public function test_staff_account_management_stays_with_administrators_and_new_accounts_need_a_password(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();
        RolePermission::query()->updateOrCreate(['module' => 'Users and roles', 'role' => 'Shop Manager'], ['is_allowed' => true]);

        $this->actingAs($admin)
            ->post(route('users.permissions.toggle'), ['module' => 'Users and roles', 'role' => 'Shop Manager'])
            ->assertSessionHas('error_message');
        $this->assertFalse($manager->hasModuleAccess('Users and roles'));

        $this->actingAs($manager)
            ->put(route('users.update', $manager), ['name' => $manager->name, 'email' => $manager->email, 'role' => 'Administrator', 'is_active' => 1])
            ->assertForbidden();
        $this->assertSame('Shop Manager', $manager->fresh()->role);

        $this->actingAs($admin)
            ->post(route('users.store'), ['name' => 'No Password Tech', 'email' => 'nopass@irepair.com', 'role' => 'Technician'])
            ->assertSessionHasErrors('password');
        $this->assertDatabaseMissing('users', ['email' => 'nopass@irepair.com']);

        $this->actingAs($admin)
            ->post(route('users.store'), ['name' => 'Weak Password Tech', 'email' => 'weak@irepair.com', 'role' => 'Technician', 'password' => 'aaaaaaaa'])
            ->assertSessionHasErrors('password');
        $this->assertDatabaseMissing('users', ['email' => 'weak@irepair.com']);

        $this->actingAs($admin)
            ->put(route('users.update', $manager), ['name' => $manager->name, 'email' => $manager->email, 'role' => $manager->role, 'is_active' => 1, 'password' => 'aaaaaaaa'])
            ->assertSessionHasErrors('password');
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

    public function test_repair_leaves_previous_technicians_bench_after_reassignment(): void
    {
        $jun = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $otherTech = User::query()->where('role', 'Technician')->whereKeyNot($jun->id)->firstOrFail();
        $ticket = RepairTicket::query()->where('technician_id', $jun->id)->firstOrFail();
        $ticket->update(['diagnosed_by_user_id' => $jun->id, 'received_by_user_id' => $jun->id]);

        $this->actingAs($jun)->get(route('dashboard'))->assertSee($ticket->ticket_number);

        $ticket->update(['technician_id' => $otherTech->id]);

        $this->actingAs($jun)->get(route('dashboard'))->assertDontSee($ticket->ticket_number);
        $this->actingAs($otherTech)->get(route('dashboard'))->assertSee($ticket->ticket_number);
    }

    public function test_cashier_cannot_adjust_parts_inventory_via_scan_and_sees_payment_queue_on_dashboard(): void
    {
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();
        $part = Part::query()->firstOrFail();
        $initialQty = $part->stock_quantity;

        $this->actingAs($cashier)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Pickup &amp; Payments', false)
            ->assertSee('Pickup &amp; payment queue', false)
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

        $this->actingAs($admin)
            ->post(route('technicians.index'), [
                'name' => 'Tech Without Password',
            ])
            ->assertMethodNotAllowed();
        $this->assertDatabaseMissing('users', ['name' => 'Tech Without Password']);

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

    public function test_newly_added_technician_sees_intake_devices_and_all_customers_while_blocked_from_others_assigned_repairs(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();

        // Admin registers a new intake device (unassigned)
        $this->actingAs($admin)->post(route('repairs.store'), [
            'customer_mode' => 'new',
            'name' => 'Elena Intake Customer',
            'mobile' => '0917-444-5566',
            'email' => 'elena.intake@example.com',
            'address' => 'Cotabato City',
            'devices' => [
                [
                    'type' => 'Phone',
                    'brand_model' => 'OnePlus 12R',
                    'problem_description' => 'Cracked display glass',
                    'has_previous_repair' => 'no',
                ],
            ],
        ])->assertRedirect();

        $intakeTicket = RepairTicket::query()
            ->whereHas('customer', static fn ($q) => $q->where('email', 'elena.intake@example.com'))
            ->firstOrFail();
        $this->assertNull($intakeTicket->technician_id);

        // Admin adds a brand-new technician account
        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'New Tech Rico',
            'email' => 'rico.new@irepair.com',
            'role' => 'Technician',
            'password' => 'Secret1234',
        ])->assertRedirect(route('users.index'));

        $newTech = User::query()->where('email', 'rico.new@irepair.com')->firstOrFail();
        $assignedToOther = RepairTicket::query()->where('ticket_number', 'RS-2041')->firstOrFail();
        $existingCustomer = Customer::query()->where('email', '!=', 'elena.intake@example.com')->firstOrFail();

        // New technician sees sidebar links for Customers & Devices and sees intake device on dashboard
        $this->actingAs($newTech)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('customers.index'), false)
            ->assertSee(route('devices.index'), false)
            ->assertSee($intakeTicket->ticket_number)
            ->assertSee('OnePlus 12R')
            ->assertDontSee($assignedToOther->ticket_number);

        // New technician sees unassigned intake device in Intake & Diagnoses, Repairs, and Devices
        $this->actingAs($newTech)
            ->get(route('repairs.index', ['scope' => 'diagnoses']))
            ->assertOk()
            ->assertSee($intakeTicket->ticket_number);

        $this->actingAs($newTech)
            ->get(route('repairs.index'))
            ->assertOk()
            ->assertSee($intakeTicket->ticket_number)
            ->assertDontSee($assignedToOther->ticket_number);

        $this->actingAs($newTech)
            ->get(route('devices.index'))
            ->assertOk()
            ->assertSee('OnePlus 12R');

        // New technician can open and diagnose the unassigned intake device
        $this->actingAs($newTech)
            ->get(route('repairs.show', $intakeTicket))
            ->assertOk()
            ->assertSee('OnePlus 12R');

        $this->actingAs($newTech)
            ->patch(route('repairs.details', $intakeTicket), [
                'findings' => 'Broken OLED assembly',
                'recommended_repair' => 'Replace OLED screen',
            ])
            ->assertRedirect();

        // New technician sees all customers in Customers directory and intake customer lookup
        $this->actingAs($newTech)
            ->get(route('customers.index'))
            ->assertOk()
            ->assertSee('Elena Intake Customer')
            ->assertSee($existingCustomer->name);

        $this->actingAs($newTech)
            ->getJson(route('repairs.intake-customers'))
            ->assertOk()
            ->assertJsonFragment(['name' => 'Elena Intake Customer'])
            ->assertJsonFragment(['name' => $existingCustomer->name]);

        // New technician is still blocked from viewing another technician's assigned repair
        $this->actingAs($newTech)
            ->get(route('repairs.show', $assignedToOther))
            ->assertForbidden();
    }
}

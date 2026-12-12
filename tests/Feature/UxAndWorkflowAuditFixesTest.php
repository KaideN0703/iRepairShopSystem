<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Device;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\RepairOrder;
use App\Models\RepairQuotation;
use App\Models\RepairTicket;
use App\Models\RolePermission;
use App\Models\SystemNotification;
use App\Models\User;
use App\Models\Warranty;
use App\Services\RepairTicketService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class UxAndWorkflowAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_intake_existing_customer_requires_customer_id_and_never_creates_blank_customer(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $initialCustomerCount = Customer::query()->count();

        $this->actingAs($admin)
            ->from(route('repairs.create'))
            ->post(route('repairs.store'), [
                'customer_mode' => 'existing',
                'customer_id' => '',
                'mobile' => '0917-555-8888',
                'devices' => [
                    [
                        'type' => 'Phone',
                        'brand_model' => 'Apple iPhone 14',
                        'problem_description' => 'Cracked OLED display',
                    ],
                ],
            ])
            ->assertRedirect(route('repairs.create'))
            ->assertSessionHasErrors('customer_id');

        $this->assertSame($initialCustomerCount, Customer::query()->count());
        $this->assertDatabaseMissing('customers', ['name' => '']);
    }

    public function test_intake_existing_customer_selected_succeeds_without_creating_duplicate_customer(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $customer = Customer::query()->firstOrFail();
        $initialCustomerCount = Customer::query()->count();
        $initialTicketCount = RepairTicket::query()->count();

        $this->actingAs($admin)
            ->from(route('repairs.create'))
            ->post(route('repairs.store'), [
                'customer_mode' => 'existing',
                'customer_id' => $customer->id,
                'mobile' => $customer->mobile,
                'email' => $customer->email,
                'address' => $customer->address,
                'devices' => [
                    [
                        'type' => 'Phone',
                        'brand_model' => 'Samsung Galaxy A54',
                        'problem_description' => 'Charging port loose',
                    ],
                ],
            ])
            ->assertRedirectContains(route('repairs.create'));

        $this->assertSame($initialCustomerCount, Customer::query()->count());
        $this->assertSame($initialTicketCount + 1, RepairTicket::query()->count());
    }

    public function test_intake_new_customer_with_valid_info_registers_customer_and_ticket(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $initialCustomerCount = Customer::query()->count();
        $initialTicketCount = RepairTicket::query()->count();

        $this->actingAs($admin)
            ->from(route('repairs.create'))
            ->post(route('repairs.store'), [
                'customer_mode' => 'new',
                'name' => 'Lorna Villanueva',
                'mobile' => '0917-444-9090',
                'email' => 'lorna.v@example.com',
                'address' => 'Poblacion, Quezon City',
                'devices' => [
                    [
                        'type' => 'Laptop',
                        'brand_model' => 'Lenovo ThinkPad T14',
                        'problem_description' => 'No power when plugged in',
                    ],
                ],
            ])
            ->assertRedirectContains(route('repairs.create'));

        $this->assertSame($initialCustomerCount + 1, Customer::query()->count());
        $this->assertSame($initialTicketCount + 1, RepairTicket::query()->count());
        $this->assertDatabaseHas('customers', [
            'name' => 'Lorna Villanueva',
            'mobile' => '0917-444-9090',
        ]);
    }

    public function test_new_customer_intake_preserves_entered_name_instead_of_reusing_customer_on_contact_conflict(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->sole();
        $existing = Customer::factory()->create([
            'name' => 'Previous Customer',
            'mobile' => '0917-555-4952',
            'email' => 'previous.contact@example.com',
        ]);
        $originalAddress = $existing->address;
        $orderCount = RepairOrder::query()->count();
        $intake = [
            'customer_mode' => 'new',
            'name' => 'New Customer',
            'mobile' => '+63 917 555 4952',
            'email' => 'PREVIOUS.CONTACT@example.com',
            'address' => 'Makati City',
            'devices' => [['type' => 'Phone', 'brand_model' => 'Test Phone', 'problem_description' => 'Screen is cracked']],
        ];

        $this->actingAs($admin)->from(route('repairs.create'))->post(route('repairs.store'), $intake)
            ->assertRedirect(route('repairs.create'))
            ->assertSessionHasErrors(['email', 'mobile'])
            ->assertSessionHasInput('name', 'New Customer');
        $this->assertSame($orderCount, RepairOrder::query()->count());
        $this->assertSame('Previous Customer', $existing->fresh()->name);
        $this->assertSame($originalAddress, $existing->fresh()->address);

        $this->post(route('repairs.store'), [...$intake, 'mobile' => '0917-555-4953', 'email' => 'new.contact@example.com'])
            ->assertSessionHasNoErrors();
        $order = RepairOrder::query()->latest('id')->firstOrFail();
        $this->assertSame('New Customer', $order->customer->name);
        $this->assertNotSame($existing->id, $order->customer_id);
    }

    public function test_intake_new_customer_without_name_fails_validation_and_creates_no_customer(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $initialCustomerCount = Customer::query()->count();
        $initialTicketCount = RepairTicket::query()->count();

        $this->actingAs($admin)
            ->from(route('repairs.create'))
            ->post(route('repairs.store'), [
                'customer_mode' => 'new',
                'name' => '   ',
                'mobile' => '0917-444-9091',
                'devices' => [
                    [
                        'type' => 'Phone',
                        'brand_model' => 'Apple iPhone 13',
                        'problem_description' => 'Battery drains fast',
                    ],
                ],
            ])
            ->assertRedirect(route('repairs.create'))
            ->assertSessionHasErrors('name');

        $this->assertSame($initialCustomerCount, Customer::query()->count());
        $this->assertSame($initialTicketCount, RepairTicket::query()->count());
        $this->assertDatabaseMissing('customers', ['name' => '']);
    }

    public function test_repair_ticket_service_rejects_existing_mode_without_customer_id(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $service = app(RepairTicketService::class);
        $initialCustomerCount = Customer::query()->count();

        $this->expectException(ValidationException::class);

        try {
            $service->registerIntake(
                customerData: [
                    'mode' => 'existing',
                    'customer_id' => null,
                    'name' => '',
                    'mobile' => '0917-555-7777',
                ],
                devicesData: [
                    [
                        'type' => 'Phone',
                        'brand_model' => 'Google Pixel 8',
                        'problem_description' => 'Screen flicker',
                    ],
                ],
                technicianId: null,
                estimateAgreed: false,
                actor: $admin,
            );
        } finally {
            $this->assertSame($initialCustomerCount, Customer::query()->count());
            $this->assertDatabaseMissing('customers', ['name' => '']);
        }
    }

    public function test_notifications_are_scoped_by_role_for_technician_cashier_inventory_and_admin(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $tech1 = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $tech2 = User::query()->create([
            'name' => 'Carlo Mendoza',
            'email' => 'carlo.tech@irepair.com',
            'role' => 'Technician',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();
        $inventory = User::query()->where('email', 'inventory@irepair.com')->firstOrFail();

        $customer = Customer::query()->firstOrFail();
        $device = Device::query()->create([
            'customer_id' => $customer->id,
            'type' => 'Phone',
            'brand_model' => 'Samsung Galaxy S23',
            'brand' => 'Samsung',
            'model' => 'Galaxy S23',
        ]);

        $ticketForTech1 = RepairTicket::query()->create([
            'ticket_number' => 'TKT-SCOPE-01',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'technician_id' => $tech1->id,
            'problem_description' => 'Charging port loose',
            'status' => 'Diagnosing',
            'quotation_status' => 'Not prepared',
        ]);

        $ticketForTech2 = RepairTicket::query()->create([
            'ticket_number' => 'TKT-SCOPE-02',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'technician_id' => $tech2->id,
            'problem_description' => 'Speaker distortion',
            'status' => 'Ready for pickup',
            'quotation_status' => 'Approved',
        ]);

        SystemNotification::query()->delete();

        SystemNotification::query()->create([
            'repair_ticket_id' => $ticketForTech1->id,
            'type' => 'Repair status update',
            'channel' => 'In-app',
            'message' => 'SCOPE-TECH1 status notice',
            'is_read' => false,
        ]);

        SystemNotification::query()->create([
            'repair_ticket_id' => $ticketForTech2->id,
            'type' => 'Ready-for-pickup alert',
            'channel' => 'Email',
            'message' => 'SCOPE-TECH2 pickup ready notice',
            'is_read' => false,
        ]);

        SystemNotification::query()->create([
            'repair_ticket_id' => null,
            'type' => 'Low inventory alert',
            'channel' => 'In-app',
            'message' => 'SCOPE-LOWSTOCK alert notice',
            'is_read' => false,
        ]);

        $this->actingAs($tech1)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('SCOPE-TECH1 status notice')
            ->assertSee('SCOPE-LOWSTOCK alert notice')
            ->assertDontSee('SCOPE-TECH2 pickup ready notice');

        $this->actingAs($cashier)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('SCOPE-TECH2 pickup ready notice')
            ->assertDontSee('SCOPE-TECH1 status notice')
            ->assertDontSee('SCOPE-LOWSTOCK alert notice');

        $this->actingAs($inventory)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('SCOPE-LOWSTOCK alert notice')
            ->assertDontSee('SCOPE-TECH1 status notice')
            ->assertDontSee('SCOPE-TECH2 pickup ready notice');

        $this->actingAs($admin)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('SCOPE-TECH1 status notice')
            ->assertSee('SCOPE-TECH2 pickup ready notice')
            ->assertSee('SCOPE-LOWSTOCK alert notice');

        $this->actingAs($cashier)
            ->post(route('notifications.read-all'))
            ->assertRedirect();

        $pickupNotif = SystemNotification::query()->where('message', 'SCOPE-TECH2 pickup ready notice')->sole();
        $techNotif = SystemNotification::query()->where('message', 'SCOPE-TECH1 status notice')->sole();
        $lowNotif = SystemNotification::query()->where('message', 'SCOPE-LOWSTOCK alert notice')->sole();

        $this->assertDatabaseHas('notification_reads', [
            'system_notification_id' => $pickupNotif->id,
            'user_id' => $cashier->id,
        ]);
        $this->assertDatabaseMissing('notification_reads', [
            'system_notification_id' => $techNotif->id,
            'user_id' => $cashier->id,
        ]);
        $this->assertDatabaseMissing('notification_reads', [
            'system_notification_id' => $lowNotif->id,
            'user_id' => $cashier->id,
        ]);
    }

    public function test_unassigned_and_technician_filters_and_declined_workload_exclusion_work_on_repairs_and_team_pages(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $customer = Customer::query()->firstOrFail();
        $device = Device::query()->firstOrFail();

        $unassigned = RepairTicket::query()->create([
            'ticket_number' => 'TKT-UNASSIGNED-99',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'technician_id' => null,
            'problem_description' => 'Screen flicker',
            'status' => 'Received',
            'quotation_status' => 'Not prepared',
        ]);

        $declined = RepairTicket::query()->create([
            'ticket_number' => 'TKT-DECLINED-99',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'technician_id' => $tech->id,
            'problem_description' => 'Motherboard short',
            'status' => 'Declined / Closed',
            'quotation_status' => 'Declined',
        ]);

        $this->actingAs($admin)
            ->get(route('repairs.index', ['status' => 'unassigned']))
            ->assertOk()
            ->assertSee($unassigned->ticket_number)
            ->assertDontSee($declined->ticket_number);

        $this->actingAs($admin)
            ->get(route('repairs.index', ['technician' => $tech->id]))
            ->assertOk()
            ->assertSee('Showing repairs assigned to')
            ->assertSee($tech->name)
            ->assertDontSee($unassigned->ticket_number);

        $this->actingAs($admin)
            ->get(route('technicians.index'))
            ->assertOk();

        $expectedOpenCount = RepairTicket::query()
            ->where('technician_id', $tech->id)
            ->whereNotIn('status', ['Completed', 'Released', 'Declined / Closed'])
            ->count();

        $this->actingAs($admin)
            ->get(route('technicians.index', ['view_tech' => $tech->id]))
            ->assertOk()
            ->assertSee("({$expectedOpenCount} active)")
            ->assertDontSee($declined->ticket_number);
    }

    public function test_manual_status_change_to_awaiting_approval_is_blocked_without_pending_quotation(): void
    {
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $customer = Customer::query()->firstOrFail();
        $device = Device::query()->firstOrFail();

        $ticket = RepairTicket::query()->create([
            'ticket_number' => 'TKT-NOQUOTE-10',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'technician_id' => $tech->id,
            'problem_description' => 'No sound on earpiece',
            'status' => 'Diagnosing',
            'quotation_status' => 'Not prepared',
        ]);

        $this->actingAs($tech)
            ->from(route('repairs.show', $ticket))
            ->patch(route('repairs.status', $ticket), [
                'status' => 'Awaiting Approval',
            ])
            ->assertRedirect(route('repairs.show', $ticket))
            ->assertSessionHasErrors('status');

        $this->assertSame('Diagnosing', $ticket->fresh()->status);
    }

    public function test_full_walk_in_workflow_across_admin_technician_customer_portal_and_cashier(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();
        $part = Part::query()->where('quantity_in_stock', '>', 2)->firstOrFail();

        // 1. Admin registers walk-in customer + device + previous repair history
        $this->actingAs($admin)
            ->post(route('repairs.store'), [
                'customer_mode' => 'new',
                'name' => 'Elena Navarro',
                'mobile' => '0917-444-7890',
                'email' => 'elena@example.com',
                'address' => 'Poblacion, Quezon City',
                'technician_id' => null,
                'devices' => [
                    [
                        'type' => 'Phone',
                        'brand_model' => 'iPhone 13 Pro',
                        'serial_imei' => 'IMEI-ELENA-13PRO',
                        'accessories' => 'MagSafe case',
                        'problem_description' => 'Battery drains fast and reboots randomly',
                        'has_previous_repair' => 'yes',
                        'previous_problem' => 'Screen replaced 8 months ago',
                        'previous_repair_performed' => 'Aftermarket LCD swap',
                        'previous_repair_provider' => 'Mall kiosk',
                        'is_same_problem' => 'no',
                    ],
                ],
            ])
            ->assertRedirect();

        $ticket = RepairTicket::query()
            ->whereHas('customer', static fn ($q) => $q->where('name', 'Elena Navarro'))
            ->firstOrFail();

        $this->assertSame('Received', $ticket->status);
        $this->assertNull($ticket->technician_id);
        $this->assertSame('7890', $ticket->customer->mobile_last4);

        // 2. Technician inspects, diagnoses, and prepares itemized estimate v1
        $this->actingAs($admin)
            ->post(route('repairs.quotations.store', $ticket), [
                'identified_problem' => 'Degraded battery cells and loose flex connector',
                'recommended_repair' => 'Install OEM battery and reseat power connector',
                'parts_confirmed' => '1',
                'parts_summary' => $part->name,
                'parts_cost' => (float) $part->selling_price,
                'labor_cost' => 650,
                'service_fee' => 100,
                'discount' => 0,
            ])
            ->assertRedirect();

        $ticket->refresh();
        $this->assertSame('Awaiting Customer Approval', $ticket->status);
        $this->assertSame('Pending', $ticket->quotation_status);

        $quotation = RepairQuotation::query()
            ->where('repair_ticket_id', $ticket->id)
            ->latest('version')
            ->firstOrFail();

        // 3. Customer checks status on public portal (sees itemized breakdown, no demo shortcut pills or fake SVGs)
        $this->get(route('portal.track'))
            ->assertOk()
            ->assertDontSee('Sample numbers:');

        $this->verifyRepairTracking($ticket);
        $this->get(route('portal.track', ['ref' => $ticket->trackingReference()]))
            ->assertOk()
            ->assertSee('Degraded battery cells and loose flex connector')
            ->assertSee('Install OEM battery and reseat power connector')
            ->assertSee('Approve estimate')
            ->assertDontSee('Sample numbers:')
            ->assertDontSee('svg+xml;base64');

        // 4. Customer approves quotation -> Manager assigns technician -> Technician performs repair -> Ready for Pickup
        $this->actingAs($admin)
            ->post(route('repairs.quotations.decision', [$ticket, $quotation]), [
                'decision' => 'Approved',
                'decision_notes' => 'Customer approved over the counter',
            ])
            ->assertRedirect();

        $this->assertSame('Awaiting Technician Assignment', $ticket->fresh()->status);

        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();
        $this->actingAs($manager)
            ->post(route('repairs.assign', $ticket), [
                'technician_id' => $tech->id,
            ])
            ->assertRedirect();

        $this->assertSame($tech->id, $ticket->fresh()->technician_id);
        $this->assertSame('Assigned', $ticket->fresh()->status);

        $this->actingAs($tech)
            ->get(route('repairs.show', $ticket))
            ->assertOk()
            ->assertSee('Screen replaced 8 months ago')
            ->assertSee($ticket->trackingReference());

        $this->actingAs($tech)
            ->post(route('repairs.parts.attach', $ticket), [
                'part_id' => $part->id,
                'quantity' => 1,
            ])
            ->assertRedirect();

        $this->actingAs($tech)
            ->patch(route('repairs.status', $ticket), ['status' => 'In Progress'])
            ->assertRedirect();
        $this->actingAs($tech)
            ->patch(route('repairs.status', $ticket), [
                'status' => 'Ready for Pickup',
                'quality_checked' => '1',
                'work_performed' => 'Installed OEM battery and reseated power connector.',
            ])
            ->assertRedirect();

        $ticket->refresh();
        $invoice = Invoice::query()->where('repair_ticket_id', $ticket->id)->firstOrFail();
        $this->assertSame('Ready for Pickup', $ticket->status);
        $this->assertSame('Unpaid', $invoice->payment_status);

        // 5. Cashier sees unified History & receipts tab without duplicate tabs, collects payment, releases device
        $this->actingAs($cashier)
            ->get(route('invoices.index', ['tab' => 'queue']))
            ->assertOk()
            ->assertSee('History &amp; receipts', false)
            ->assertSee($invoice->invoice_number);

        $this->actingAs($cashier)
            ->post(route('invoices.pay', $invoice), [
                'payment_method' => 'Cash',
                'amount_received' => $invoice->total_due,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($cashier)
            ->post(route('invoices.release', $invoice), ['identity_confirmed' => '1'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $ticket->refresh();
        $invoice->refresh();
        $this->assertSame('Paid', $invoice->payment_status);
        $this->assertSame('Released', $ticket->status);
        $this->assertTrue(Warranty::query()->where('repair_ticket_id', $ticket->id)->exists());
    }

    public function test_declined_quotation_closes_ticket_and_blocks_proceeding_to_repair(): void
    {
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $customer = Customer::query()->firstOrFail();
        $device = Device::query()->firstOrFail();

        $ticket = RepairTicket::query()->create([
            'ticket_number' => 'TKT-DECLINE-WORKFLOW',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'received_by_user_id' => $tech->id,
            'diagnosed_by_user_id' => $tech->id,
            'technician_id' => null,
            'problem_description' => 'Water damaged logic board',
            'status' => 'Diagnosing',
            'quotation_status' => 'Pending',
        ]);

        $this->actingAs($tech)
            ->post(route('repairs.quotations.store', $ticket), [
                'identified_problem' => 'Corroded PMIC',
                'recommended_repair' => 'Board-level IC replacement',
                'parts_confirmed' => '1',
                'parts_cost' => 1500,
                'labor_cost' => 1800,
                'service_fee' => 0,
                'discount' => 0,
            ])
            ->assertRedirect();

        $quotation = RepairQuotation::query()
            ->where('repair_ticket_id', $ticket->id)
            ->latest('version')
            ->firstOrFail();

        $this->actingAs($tech)
            ->post(route('repairs.quotations.decision', [$ticket, $quotation]), [
                'decision' => 'Declined',
                'decision_notes' => 'Customer declined repair cost',
            ])
            ->assertRedirect();

        $ticket->refresh();
        $this->assertSame('Estimate Declined', $ticket->status);
        $this->assertSame('Declined', $ticket->quotation_status);

        $this->actingAs($tech)
            ->patch(route('repairs.status', $ticket), [
                'status' => 'In Progress',
            ])
            ->assertForbidden();

        $this->assertSame('Estimate Declined', $ticket->fresh()->status);
    }

    public function test_unified_repair_workbench_renders_complete_workflow_and_printable_documents_across_roles(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();
        $ticket = RepairTicket::query()->where('ticket_number', 'RS-2041')->firstOrFail();

        // Admin sees Technician Assignment, Schedule & Accountability, Printable Documents, and Counter Invoice action
        $this->actingAs($admin)
            ->get(route('repairs.show', $ticket))
            ->assertOk()
            ->assertSee('Device Status Progress')
            ->assertSee('Schedule &amp; accountability', false)
            ->assertSee('Save schedule', false)
            ->assertSee('Customer slip')
            ->assertSee(route('invoices.show', $ticket->invoice));

        // Admin updating schedule via Schedule & accountability form preserves inspection flags
        $ticket->update(['powers_on' => false]);
        $this->actingAs($admin)
            ->patch(route('repairs.details', $ticket), [
                'due_label' => 'Nov 02',
            ])
            ->assertRedirect();

        $ticket->refresh();
        $this->assertFalse($ticket->powers_on);
        $this->assertSame('Nov 02', $ticket->due_label);

        // Assigned Technician sees Save schedule & Customer slip, NOT counter invoice page link
        $this->actingAs($tech)
            ->get(route('repairs.show', $ticket))
            ->assertOk()
            ->assertSee('Save schedule')
            ->assertDontSee('Save assignment &amp; schedule', false)
            ->assertDontSee('View invoice')
            ->assertSee('Customer slip');

        // Shop Manager sees Operations Manager & Technician assignment without technician mutation controls
        $this->actingAs($manager)
            ->get(route('repairs.show', $ticket))
            ->assertOk()
            ->assertSee('Operations Manager')
            ->assertSee('Device Status Progress')
            ->assertDontSee('Save schedule')
            ->assertDontSee('Save inspection &amp; diagnosis', false)
            ->assertDontSee('Save progress update');
    }

    public function test_quick_view_drawer_is_read_only_summary_without_duplicate_forms_and_links_to_workbench(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $techB = User::query()->where('email', 'carlo@irepair.com')->firstOrFail();
        $ticket = RepairTicket::query()->where('ticket_number', 'RS-2041')->firstOrFail();

        $response = $this->actingAs($admin)
            ->get(route('repairs.index', ['ticket' => $ticket->ticket_number]))
            ->assertOk();

        $response->assertSee('data-ticket-drawer', false)
            ->assertSee('Quick view')
            ->assertSee($ticket->ticket_number)
            ->assertSee($ticket->customer->name)
            ->assertSee($ticket->device->brand_model)
            ->assertSee('Open Repair Workbench')
            ->assertSee(route('repairs.show', $ticket), false);

        // Verify duplicate workflow forms were removed from the Quick View Drawer
        $response->assertDontSee('Save diagnosis')
            ->assertDontSee('Upload before photo')
            ->assertDontSee('Attach part')
            ->assertDontSee('Send reply')
            ->assertDontSee('Assigned technician (Admin override)');

        // Unauthorized Technician still cannot open another technician's ticket in the drawer
        $this->actingAs($techB)
            ->get(route('repairs.index', ['ticket' => $ticket->ticket_number]))
            ->assertOk()
            ->assertDontSee('data-ticket-drawer', false);
    }

    public function test_cashier_queue_separates_collection_release_and_returns_and_receipts_aliases_history(): void
    {
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();

        $queueResponse = $this->actingAs($cashier)
            ->get(route('invoices.index', ['tab' => 'queue']))
            ->assertOk();

        $awaitingPaymentCount = (int) $queueResponse->viewData('awaitingPaymentCount');
        $awaitingReleaseCount = (int) $queueResponse->viewData('awaitingReleaseCount');
        $queueResponse->assertSee('Collect payment ('.$awaitingPaymentCount.')')
            ->assertSee('Release paid device ('.$awaitingReleaseCount.')')
            ->assertSee('Return without repair (')
            ->assertSee('History &amp; receipts (', false);

        $receiptsAliasResponse = $this->actingAs($cashier)
            ->get(route('invoices.index', ['tab' => 'receipts']))
            ->assertOk();

        $this->assertSame('history', $receiptsAliasResponse->viewData('tab'));
    }

    public function test_returns_queue_links_managers_to_order_details_without_the_cashier_action(): void
    {
        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();
        $device = Device::query()->with('customer')->firstOrFail();
        $order = RepairOrder::begin($device->customer, $cashier);
        $job = $order->jobs()->create([
            'ticket_number' => 'JOB-RETURN-QUEUE',
            'customer_id' => $device->customer_id,
            'device_id' => $device->id,
            'problem_description' => 'Unable to source replacement board.',
            'status' => RepairTicket::STATUS_UNREPAIRABLE,
        ]);
        $orderUrl = route('repair-orders.show', ['repairOrder' => $order, 'device' => $job->id]);
        $queueUrl = route('invoices.index', ['tab' => 'returns']);

        $this->actingAs($manager)->get($queueUrl)->assertOk()
            ->assertSee($orderUrl)->assertDontSee($orderUrl.'#order-release-heading');
        $this->actingAs($cashier)->get($queueUrl)->assertOk()
            ->assertSee($orderUrl.'#order-release-heading');
    }

    public function test_demo_seeder_uses_standardized_workflow_statuses(): void
    {
        $this->assertSame(0, RepairTicket::query()->whereIn('status', ['Under repair', 'Completed', 'Received'])->count());
        $this->assertDatabaseHas('repair_tickets', [
            'ticket_number' => 'RS-2041',
            'status' => 'In Progress',
        ]);
        $this->assertDatabaseHas('repair_tickets', [
            'ticket_number' => 'RS-2034',
            'status' => 'Ready for pickup',
        ]);
    }

    public function test_layout_ergonomics_inventory_dashboard_cashier_nav_and_topbar_deduplication(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $inventory = User::query()->where('email', 'inventory@irepair.com')->firstOrFail();
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('aria-label="Settings"', false)
            ->assertSee(route('settings.index'), false);

        $this->actingAs($inventory)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Low &amp; out-of-stock alerts', false)
            ->assertSee('Batteries on hand')
            ->assertSee('LCDs on hand');

        $invoice = Invoice::query()->whereHas('repairTicket', static fn ($q) => $q->where('status', '!=', 'Released'))->firstOrFail();
        $this->actingAs($cashier)
            ->get(route('invoices.show', $invoice))
            ->assertOk()
            ->assertSee('class="ni on" aria-current="page"', false);
    }

    public function test_intake_offers_existing_customer_only_to_staff_who_can_view_customers(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $technician = User::factory()->technician()->create();
        RolePermission::query()->updateOrCreate(['module' => 'Repairs', 'role' => 'Technician'], ['is_allowed' => true]);
        RolePermission::query()->updateOrCreate(['module' => 'Customers', 'role' => 'Technician'], ['is_allowed' => false]);

        $this->actingAs($admin)
            ->get(route('repairs.create'))
            ->assertOk()
            ->assertSee('value="existing"', false)
            ->assertDontSee('<input type="hidden" name="customer_mode"', false);

        $this->actingAs($technician)
            ->get(route('repairs.create'))
            ->assertOk()
            ->assertSee('<input type="hidden" name="customer_mode" value="new">', false)
            ->assertDontSee('value="existing"', false);
    }

    public function test_administrator_can_open_add_line_item_dialog_on_unlocked_invoice(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $invoice = Invoice::query()->whereNull('paid_at')->firstOrFail();
        $invoice->forceFill(['approved_quotation_id' => null])->save();

        $this->actingAs($admin)
            ->get(route('invoices.show', $invoice))
            ->assertOk()
            ->assertSee('aria-labelledby="addItemOpen-title"', false)
            ->assertSee('id="li-d"', false)
            ->assertSee('action="'.route('invoices.items.store', $invoice).'"', false);
    }

    public function test_intake_requires_customer_email_and_address(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $initialCustomerCount = Customer::query()->count();

        $this->actingAs($admin)
            ->from(route('repairs.create'))
            ->post(route('repairs.store'), [
                'customer_mode' => 'new',
                'name' => 'Test Walkin',
                'mobile' => '0917-555-8888',
                'email' => '',
                'address' => '',
                'devices' => [
                    [
                        'type' => 'Phone',
                        'brand_model' => 'Apple iPhone 14',
                        'problem_description' => 'Cracked OLED display',
                    ],
                ],
            ])
            ->assertRedirect(route('repairs.create'))
            ->assertSessionHasErrors(['email', 'address']);

        $this->assertSame($initialCustomerCount, Customer::query()->count());
    }
}

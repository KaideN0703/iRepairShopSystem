<?php

namespace Tests\Feature;

use App\Mail\CustomerReplyMail;
use App\Mail\DatabaseBackupMail;
use App\Mail\LowStockAlertMail;
use App\Mail\PaymentReceiptMail;
use App\Mail\RepairStatusUpdatedMail;
use App\Mail\TestEmailMail;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerMessage;
use App\Models\DatabaseBackup;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\RepairTicket;
use App\Models\RepairTicketPhoto;
use App\Models\ShopSetting;
use App\Models\SystemNotification;
use App\Models\User;
use App\Models\Warranty;
use App\Services\BackupService;
use App\Services\EmailService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RepairShopWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_staff_can_sign_in_and_login_audit_is_recorded(): void
    {
        $response = $this->post(route('login.submit'), [
            'email' => 'lea@irepair.com',
            'password' => 'password',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();

        $this->assertTrue(
            AuditLog::query()
                ->where('category', 'login')
                ->where('actor_name', 'Lea Ramos')
                ->exists()
        );
    }

    public function test_failed_sign_ins_lock_only_that_account_and_explain_the_wait(): void
    {
        foreach (range(1, 5) as $attempt) {
            $this->post(route('login.submit'), ['email' => 'lea@irepair.com', 'password' => 'wrong-password'])
                ->assertSessionHas('auth_error', 'Incorrect email or password. Try again, or ask your administrator to reset it.');
        }

        $this->post(route('login.submit'), ['email' => 'lea@irepair.com', 'password' => 'password'])
            ->assertSessionHas('auth_error', fn (string $message): bool => str_starts_with($message, 'Too many failed sign-in attempts.'));
        $this->assertGuest();

        foreach (['admin@irepair.com', 'jun@irepair.com', 'cashier@irepair.com', 'inventory@irepair.com', 'lea@irepair.com'] as $email) {
            if ($email === 'lea@irepair.com') {
                $this->travel(61)->seconds();
            }

            $this->post(route('login.submit'), ['email' => $email, 'password' => 'password'])
                ->assertRedirect(route('dashboard'));
            $this->post(route('logout'));
        }
    }

    public function test_all_staff_portal_modules_and_merged_views_render_cleanly(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $ticket = RepairTicket::query()->where('ticket_number', 'RS-2041')->firstOrFail();
        $invoice = Invoice::query()->where('invoice_number', 'INV-2041')->firstOrFail();

        $routes = [
            route('dashboard'),
            route('dashboard', ['ticket' => 'RS-2041']),
            route('repairs.index'),
            route('repairs.create'),
            route('repairs.show', $ticket),
            route('devices.index'),
            route('customers.index'),
            route('parts.index'),
            route('suppliers.index'),
            route('invoices.index'),
            route('invoices.show', $invoice),
            route('warranty.index'),
            route('technicians.index'),
            route('reports.index'),
            route('notifications.index'),
            route('users.index'),
            route('audit.index'),
            route('backups.index'),
            route('settings.index'),
        ];

        foreach ($routes as $url) {
            $this->actingAs($admin)
                ->get($url)
                ->assertOk();
        }

        $this->actingAs($admin)
            ->get(route('repairs.show', $ticket))
            ->assertOk()
            ->assertSee('RepairDesk')
            ->assertSee('Dashboard')
            ->assertSee(($ticket->repair_order_id ? 'Repair order ' : 'Repair ').$ticket->trackingReference());

        $this->actingAs($admin)
            ->get(route('invoices.show', $invoice))
            ->assertOk()
            ->assertSee('RepairDesk')
            ->assertSee('Transactions');

        $this->actingAs($admin)
            ->get(route('invoices.index'))
            ->assertOk()
            ->assertDontSee('Toggle paid')
            ->assertSee('table-scroll-wrap', false)
            ->assertSee('shop-table', false)
            ->assertSee('<th scope="col">Reference</th>', false)
            ->assertSee('Approved quotation', false);

        $this->actingAs($admin)
            ->get(route('invoices.index', ['ticket' => 'RS-2041']))
            ->assertOk()
            ->assertSee('data-ticket-drawer', false)
            ->assertSee('Close');

        $this->actingAs($admin)
            ->get(route('customers.index'))
            ->assertOk()
            ->assertSee(route('repairs.create'));
    }

    public function test_registering_customer_navigates_to_new_repair_page_with_prefilled_data(): void
    {
        $technician = User::query()->where('email', 'jun@irepair.com')->firstOrFail();

        $response = $this->actingAs($technician)->post(route('customers.store'), [
            'name' => 'Eduardo Manalo',
            'mobile' => '0918-777-9911',
            'email' => 'eduardo@example.com',
            'address' => 'Makati City',
            'device_owned' => 'iPhone 13',
        ]);

        $customer = Customer::query()->where('email', 'eduardo@example.com')->firstOrFail();

        $response->assertRedirect(route('repairs.create', ['customer_id' => $customer->id]));

        $this->actingAs($technician)
            ->get(route('repairs.create', ['customer_id' => $customer->id]))
            ->assertOk()
            ->assertSee('Eduardo Manalo')
            ->assertSee('Register repair');
    }

    public function test_multi_device_intake_creates_customer_devices_single_reference_and_invoice(): void
    {
        $technician = User::query()->where('email', 'jun@irepair.com')->firstOrFail();

        $response = $this->actingAs($technician)->post(route('repairs.store'), [
            'customer_mode' => 'new',
            'name' => 'Paolo Reyes',
            'mobile' => '0917-888-5678',
            'email' => 'paolo@example.com',
            'address' => 'Quezon City',
            'estimate_agreed' => '1',
            'devices' => [
                [
                    'type' => 'Phone',
                    'brand_model' => 'Pixel 8 Pro',
                    'serial_imei' => 'IMEI-998811',
                    'accessories' => 'USB-C cable',
                    'problem_description' => 'Cracked OLED panel',
                    'agreed_estimate' => '4500',
                    'has_previous_repair' => 'no',
                ],
                [
                    'type' => 'Tablet',
                    'brand_model' => 'iPad Mini 6',
                    'serial_imei' => 'SN-442200',
                    'accessories' => 'Smart folio',
                    'problem_description' => 'Battery drains quickly',
                    'agreed_estimate' => '2800',
                    'has_previous_repair' => 'not_sure',
                ],
            ],
        ]);

        $customer = Customer::query()->where('email', 'paolo@example.com')->firstOrFail();
        $order = $customer->repairOrders()->sole();
        $response->assertRedirect(route('repairs.create', ['registered' => $order->reference_number]));
        $this->assertSame('5678', $customer->mobile_last4);
        $this->assertSame(2, $customer->devices()->count());
        $jobs = $order->jobs()->with('invoice')->get();
        $this->assertCount(2, $jobs);
        $this->assertCount(2, $jobs->pluck('ticket_number')->unique());
        $this->assertSame([$technician->id], $jobs->pluck('received_by_user_id')->unique()->all());
        $this->assertSame([null], $jobs->pluck('technician_id')->unique()->all());
        $this->assertSame(7300.0, (float) $jobs->sum(fn (RepairTicket $job) => $job->invoice->total_due));
    }

    public function test_technician_workflow_deducts_stock_notifies_customer_and_cashier_releases_with_warranty(): void
    {
        Mail::fake();

        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();
        $ticket = RepairTicket::query()->where('ticket_number', 'RS-2041')->firstOrFail();
        $part = Part::query()->where('code', 'P-003')->firstOrFail();
        $initialStock = $part->stock_quantity;

        // 1. Save inspection & diagnosis
        $this->actingAs($tech)->patch(route('repairs.details', $ticket), [
            'inspection_form' => '1',
            'powers_on' => '1',
            'findings' => 'OLED assembly shattered; flex port loose.',
            'recommended_repair' => 'Replace OLED assembly and secure display flex connector.',
            'customer_explanation' => 'Fitting a new display assembly and securing connector.',
        ])->assertRedirect();

        // 2. Attach an inventory part on an approved repair and confirm stock decreases
        $this->actingAs($tech)->post(route('repairs.parts.attach', $ticket), [
            'part_id' => $part->id,
            'quantity' => 1,
        ])->assertRedirect();

        $this->assertSame($initialStock - 1, $part->fresh()->stock_quantity);

        $this->actingAs($tech)->patch(route('repairs.status', $ticket), [
            'status' => 'Ready for Pickup',
            'work_performed' => 'Replaced OLED assembly.',
        ])->assertSessionHasErrors('quality_checked');

        // 3. Mark Ready for Pickup -> sends email & logs notification
        $this->actingAs($tech)->patch(route('repairs.status', $ticket), [
            'status' => 'Ready for Pickup',
            'work_performed' => 'Replaced OLED assembly and secured flex connector.',
            'quality_checked' => '1',
            'note' => 'Passed touch and brightness QA.',
            'notify_customer' => '1',
        ])->assertRedirect();

        Mail::assertSent(RepairStatusUpdatedMail::class);
        $this->assertTrue(
            SystemNotification::query()
                ->where('repair_ticket_id', $ticket->id)
                ->where('type', 'Ready-for-pickup alert')
                ->exists()
        );

        // 4. Technician CANNOT mark Released directly (Cashier handles payment & release)
        $this->actingAs($tech)->patch(route('repairs.status', $ticket), [
            'status' => 'Released',
        ])->assertSessionHasErrors('status');

        // 5. Cashier records payment and then completes device release -> creates Warranty
        $invoice = $ticket->fresh()->invoice;
        $this->actingAs($cashier)->post(route('invoices.pay', $invoice), [
            'payment_method' => 'Cash',
            'amount_received' => (float) $invoice->total_due,
        ])->assertRedirect();

        $this->actingAs($cashier)->post(route('invoices.release', $invoice), [
            'received_by_name' => 'Marites Dela Cruz',
            'identity_confirmed' => '1',
        ])->assertRedirect();

        $this->assertSame('Released', $ticket->fresh()->status);
        $this->assertSame($cashier->id, $ticket->fresh()->released_by_user_id);
        $this->assertTrue(
            Warranty::query()->where('repair_ticket_id', $ticket->id)->exists()
        );
    }

    public function test_counter_payment_calculates_change_marks_invoice_paid_and_emails_receipt(): void
    {
        Mail::fake();

        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();
        // INV-2039 belongs to RS-2039 which is Ready for pickup + Approved + Unpaid
        $invoice = Invoice::query()->where('invoice_number', 'INV-2039')->firstOrFail();
        $expectedTotal = (float) $invoice->total_due;

        $this->actingAs($cashier)->post(route('invoices.pay', $invoice), [
            'payment_method' => 'Cash',
            'amount_received' => $expectedTotal + 500,
        ])->assertRedirect();

        $invoice->refresh();
        $this->assertTrue($invoice->isPaid());
        $this->assertSame($cashier->id, $invoice->processed_by_user_id);
        $this->assertEqualsWithDelta(500.00, (float) $invoice->change_given, 0.01);

        Mail::assertSent(PaymentReceiptMail::class);
    }

    public function test_customer_portal_tracks_by_reference_number_and_supports_two_way_messaging(): void
    {
        Mail::fake();

        $this->get(route('portal.track', ['ref' => 'RS-9999']))
            ->assertOk()
            ->assertSee('We could not find a repair with reference RS-9999')
            ->assertDontSee('Verify your repair')
            ->assertDontSee('Samsung Galaxy A54');

        $this->getJson(route('portal.track', ['ref' => 'RS-9999']))
            ->assertNotFound()
            ->assertJsonPath('found', false);

        $ticket = RepairTicket::query()->where('ticket_number', 'RS-2041')->firstOrFail();

        $this->getJson(route('portal.track', ['ref' => $ticket->trackingReference()]))
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('redirect_url', route('portal.track', ['ref' => $ticket->trackingReference()], false));

        $this->verifyRepairTracking($ticket);
        $this->get(route('portal.track', ['ref' => $ticket->trackingReference()]))
            ->assertOk()
            ->assertSee('Samsung Galaxy A54')
            ->assertSee($ticket->trackingReference())
            ->assertSee('aria-current="step"', false)
            ->assertDontSee('role="progressbar"', false)
            ->assertSee('Repair tracking timeline')
            ->assertDontSee('Track another repair')
            ->assertDontSee('Last four digits');

        $this->post(route('portal.messages.store'), [
            'ref' => $ticket->trackingReference(),
            'body' => 'Hello shop, is the screen protector installed too?',
        ])->assertRedirect(route('portal.track', [
            'ref' => $ticket->trackingReference(),
            'tab' => 'messages',
        ]));

        $this->assertTrue($ticket->messages()->where('body', 'Hello shop, is the screen protector installed too?')->exists());

        // Assigned Technician replies -> emails customer
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $this->actingAs($tech)->post(route('repairs.messages.reply', $ticket), [
            'body' => 'Yes Marites, the tempered glass protector is installed!',
        ])->assertRedirect();

        Mail::assertSent(CustomerReplyMail::class);
    }

    public function test_skeleton_loading_placeholders_render_across_staff_auth_and_portal_layouts(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('auth-skeleton-layer', false)
            ->assertSee('top-loading-bar', false);

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('auth-skeleton-layer', false);

        $this->get(route('portal.track'))
            ->assertOk()
            ->assertSee('portal-skeleton-layer', false)
            ->assertSee('slow-net-toast', false)
            ->assertSee('display: none !important;', false);

        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();

        $this->actingAs($manager)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('staff-skeleton-layer', false)
            ->assertSee('sk-variant-dashboard', false)
            ->assertSee('drawer-skeleton-layer', false)
            ->assertSee('slow-net-toast', false)
            ->assertSee('display: none !important;', false);

        $this->actingAs($manager)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('data-no-skeleton', false);
    }

    public function test_toast_notifications_render_and_flash_on_adding_and_deleting(): void
    {
        $inventory = User::query()->where('email', 'inventory@irepair.com')->firstOrFail();
        $part = Part::query()->firstOrFail();

        // 1. Toast container is rendered in staff layout
        $this->actingAs($inventory)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('id="toast-container"', false)
            ->assertSee('toastManager', false);

        // 2. Inventory Staff deleting an item produces a delete toast flash
        $deleteResponse = $this->actingAs($inventory)->delete(route('parts.destroy', $part));
        $deleteResponse->assertRedirect(route('parts.index'));
        $deleteResponse->assertSessionHas('status_message', 'Part deleted from inventory.');

        $followDelete = $this->actingAs($inventory)->get(route('parts.index'));
        $followDelete->assertOk();
        $followDelete->assertSee('Part deleted from inventory.');
    }

    public function test_admin_can_update_email_settings_and_send_test_email(): void
    {
        Mail::fake();

        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();

        // 1. Update settings with SMTP configuration
        $response = $this->actingAs($admin)->post(route('settings.update'), [
            'shop_name' => 'iRepair Premier Lab',
            'branch_name' => 'BGC Branch',
            'contact_number' => '0917-000-1122',
            'notify_in_system' => '1',
            'notification_channel' => 'Email',
            'warranty_days' => '120',
            'default_reorder_level' => '3',
            'mail_mailer' => 'smtp',
            'mail_from_address' => 'service@irepair.com',
            'mail_from_name' => 'iRepair Premier',
            'mail_host' => 'smtp.mailtrap.io',
            'mail_port' => '2525',
            'mail_encryption' => 'tls',
            'mail_username' => 'testuser',
            'mail_password' => 'secret123',
        ]);

        $response->assertRedirect(route('settings.index'));
        $response->assertSessionHas('status_message', 'Settings and email configuration saved.');

        $this->assertSame('iRepair Premier Lab', ShopSetting::getValue('shop_name'));
        $this->assertSame('smtp', ShopSetting::getValue('mail_mailer'));
        $this->assertSame('service@irepair.com', ShopSetting::getValue('mail_from_address'));
        $this->assertNotSame('secret123', ShopSetting::getValue('mail_password'));
        app(EmailService::class)->configureMailer();
        $this->assertSame('secret123', config('mail.mailers.smtp.password'));

        // 2. Dispatch a test email with inline SMTP host normalization (e.g. smt@gmail.com -> smtp.gmail.com)
        $testResponse = $this->actingAs($admin)->post(route('settings.test-email'), [
            'mail_host' => 'smt@gmail.com',
            'mail_port' => '587',
            'mail_encryption' => 'tls',
        ]);

        $testResponse->assertRedirect(route('settings.index'));
        $testResponse->assertSessionHas('status_message');
        $this->assertSame('smtp.gmail.com', ShopSetting::getValue('mail_host'));

        Mail::assertSent(TestEmailMail::class, static function (TestEmailMail $mail) use ($admin): bool {
            return $mail->hasTo($admin->email);
        });

        $this->assertTrue(
            AuditLog::query()
                ->where('action_text', 'like', "%sent a test email to {$admin->email}%")
                ->exists()
        );
    }

    public function test_staff_can_resend_payment_receipt_and_repair_status_emails(): void
    {
        Mail::fake();

        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        // INV-2039 is eligible in Cashier queue; RS-2041 is assigned to Jun
        $invoice = Invoice::query()->where('invoice_number', 'INV-2039')->firstOrFail();
        $ticket = RepairTicket::query()->where('ticket_number', 'RS-2041')->firstOrFail();

        // 1. Cashier resends payment receipt email on an eligible invoice
        $receiptResponse = $this->actingAs($cashier)->post(route('invoices.email-receipt', $invoice), [
            'email' => 'customer.receipt@example.com',
        ]);

        $receiptResponse->assertRedirect();
        $receiptResponse->assertSessionHas('status_message', 'Payment receipt for INV-2039 emailed to customer.receipt@example.com.');
        Mail::assertSent(PaymentReceiptMail::class);

        // 2. Assigned Technician resends repair status update email
        $statusResponse = $this->actingAs($tech)->post(route('repairs.resend-email', $ticket), [
            'email' => 'customer.status@example.com',
        ]);

        $statusResponse->assertRedirect();
        $statusResponse->assertSessionHas('status_message', "Repair status update ({$ticket->status}) emailed to customer.status@example.com.");
        Mail::assertSent(RepairStatusUpdatedMail::class);
    }

    public function test_mail_failures_are_safely_caught_and_create_system_notification(): void
    {
        // Simulate mailer throwing an exception
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('Connection to mail host timed out'));

        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $ticket = RepairTicket::query()->where('ticket_number', 'RS-2041')->firstOrFail();

        // Updating repair status must NOT crash with 500 when mail transport fails
        $response = $this->actingAs($tech)->patch(route('repairs.status', $ticket), [
            'status' => 'Ready for Pickup',
            'work_performed' => 'Bench QA passed.',
            'quality_checked' => '1',
            'notify_customer' => '1',
            'note' => 'Bench QA passed.',
        ]);

        $response->assertRedirect();
        $this->assertSame('Ready for Pickup', $ticket->fresh()->status);

        // A failure notification is logged
        $this->assertTrue(
            SystemNotification::query()
                ->where('repair_ticket_id', $ticket->id)
                ->where('type', 'Email delivery failed')
                ->where('message', 'like', '%Could not deliver Ready for Pickup email%')
                ->exists()
        );
    }

    public function test_disabling_email_notification_channel_suppresses_automated_status_emails(): void
    {
        Mail::fake();

        ShopSetting::setValue('notification_channel', 'None');

        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $ticket = RepairTicket::query()->where('ticket_number', 'RS-2041')->firstOrFail();

        $this->actingAs($tech)->patch(route('repairs.status', $ticket), [
            'status' => 'In Progress',
            'notify_customer' => '1',
            'note' => 'Disassembled and parts swapped.',
        ])->assertRedirect();

        Mail::assertNothingSent();
    }

    public function test_all_mailables_render_plain_professional_html_and_text_content_cleanly(): void
    {
        $ticket = RepairTicket::query()->where('ticket_number', 'RS-2041')->firstOrFail();
        $invoice = Invoice::query()->where('invoice_number', 'INV-2041')->firstOrFail();
        $part = Part::query()->where('code', 'P-003')->firstOrFail();
        $message = CustomerMessage::query()->create([
            'repair_ticket_id' => $ticket->id,
            'sender_type' => 'staff',
            'sender_name' => 'Lea Ramos',
            'body' => 'Your replacement display assembly has arrived at our service bench.',
            'is_read' => false,
        ]);

        $statusMail = new RepairStatusUpdatedMail($ticket);
        $statusMail->assertSeeInHtml($ticket->ticket_number);
        $statusMail->assertSeeInHtml('View Repair Status');
        $statusMail->assertDontSeeInHtml('#F4F2ED', false);
        $statusMail->assertDontSeeInHtml('Main branch');
        $statusMail->assertSeeInText($ticket->ticket_number);
        $statusMail->assertDontSeeInText('Main branch');

        $replyMail = new CustomerReplyMail($ticket, $message);
        $replyMail->assertSeeInHtml('Your replacement display assembly has arrived at our service bench.');
        $replyMail->assertSeeInHtml('Reply in Customer Portal');
        $replyMail->assertDontSeeInHtml('#F4F2ED', false);
        $replyMail->assertDontSeeInHtml('Main branch');
        $replyMail->assertSeeInText('Your replacement display assembly has arrived at our service bench.');
        $replyMail->assertDontSeeInText('Main branch');

        $receiptMail = new PaymentReceiptMail($invoice);
        $receiptMail->assertSeeInHtml($invoice->invoice_number);
        $receiptMail->assertSeeInHtml('Warranty Terms:');
        $receiptMail->assertDontSeeInHtml('#F4F2ED', false);
        $receiptMail->assertDontSeeInHtml('Main branch');
        $receiptMail->assertSeeInText($invoice->invoice_number);
        $receiptMail->assertDontSeeInText('Main branch');

        $testMail = new TestEmailMail('Lea Ramos', 'iRepair Gadget Service Center', 'smtp', 'smtp.gmail.com');
        $testMail->assertSeeInHtml('Gmail (SMTP)');
        $testMail->assertDontSeeInHtml('smtp.gmail.com');
        $testMail->assertSeeInHtml('Lea Ramos');
        $testMail->assertDontSeeInHtml('#F4F2ED', false);
        $testMail->assertDontSeeInHtml('Main branch');
        $testMail->assertSeeInText('Gmail (SMTP)');
        $testMail->assertDontSeeInText('smtp.gmail.com');
        $testMail->assertDontSeeInText('Main branch');

        $lowStockMail = new LowStockAlertMail($part, 'iRepair Gadget Service Center');
        $lowStockMail->assertSeeInHtml($part->code);
        $lowStockMail->assertSeeInHtml('Open Parts Inventory');
        $lowStockMail->assertDontSeeInHtml('#F4F2ED', false);
        $lowStockMail->assertDontSeeInHtml('Main branch');
        $lowStockMail->assertSeeInText($part->code);
        $lowStockMail->assertDontSeeInText('Main branch');
    }

    public function test_default_views_and_settings_exclude_main_branch_text_and_allow_blank_branch(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('dashboard', ['ticket' => 'RS-2041']))
            ->assertOk()
            ->assertDontSee('Main branch');

        $this->actingAs($admin)
            ->get(route('settings.index'))
            ->assertOk()
            ->assertDontSee('Main branch');

        $this->actingAs($admin)->post(route('settings.update'), [
            'shop_name' => 'iRepair Gadget Service Center',
            'branch_name' => '',
            'contact_number' => '0917-555-0192',
            'notify_in_system' => '1',
            'notification_channel' => 'Email',
            'warranty_days' => '90',
            'default_reorder_level' => '2',
            'mail_mailer' => 'log',
            'mail_from_address' => 'noreply@irepair.com',
            'mail_from_name' => 'iRepair Gadget Service Center',
        ])->assertRedirect(route('settings.index'));

        $this->assertSame('', ShopSetting::getValue('branch_name'));
    }

    public function test_non_admin_staff_cannot_access_or_update_settings_and_links_are_hidden(): void
    {
        $technician = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();

        // 1. Non-admin staff cannot access Settings page or actions
        $this->actingAs($technician)
            ->get(route('settings.index'))
            ->assertForbidden();

        $this->actingAs($technician)
            ->post(route('settings.update'), ['shop_name' => 'Hacked Name'])
            ->assertForbidden();

        $this->actingAs($manager)
            ->get(route('settings.index'))
            ->assertForbidden();

        // 2. Settings links are hidden from non-admin dashboard and sidebar
        $this->actingAs($technician)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(route('settings.index'));

        $this->actingAs($manager)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(route('settings.index'));

        // 3. Administrator retains full access and sees settings links
        $this->actingAs($admin)
            ->get(route('settings.index'))
            ->assertOk();

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('settings.index'));

        $this->actingAs($admin)
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee('Settings');
    }

    public function test_ticket_drawer_renders_with_native_dismissal_and_preserves_quick_view(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();

        $response = $this->actingAs($admin)
            ->get(route('repairs.index', ['ticket' => 'RS-2041']))
            ->assertOk();

        $response->assertSee('<dialog data-ticket-drawer', false)
            ->assertSee('closedby="any"', false)
            ->assertSee('x-modal="true"', false)
            ->assertSee('<form method="dialog">', false)
            ->assertSee('tab-content-pane', false);

        $response->assertSee('x-transition:enter="transition ease-out duration-200 transform"', false);
    }

    public function test_admin_can_view_backup_page_with_automated_offsite_status_and_saved_backups(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();

        $response = $this->actingAs($admin)
            ->get(route('backups.index'))
            ->assertOk();

        $response->assertSee('Create backup snapshot')
            ->assertSee('Automated daily off-site backups')
            ->assertSee('Saved backups & recovery snapshots')
            ->assertSee('Back up now');
    }

    public function test_admin_can_update_automated_offsite_backup_settings(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();

        $response = $this->actingAs($admin)
            ->post(route('backups.settings'), [
                'backup_auto_enabled' => '1',
                'backup_auto_time' => '03:15',
                'backup_auto_email' => 'offsite-archive@irepair.com',
                'backup_retention_days' => 45,
            ]);

        $response->assertRedirect(route('backups.index'))
            ->assertSessionHas('status_message');

        $this->assertSame('1', ShopSetting::getValue('backup_auto_enabled'));
        $this->assertSame('03:15', ShopSetting::getValue('backup_auto_time'));
        $this->assertSame('offsite-archive@irepair.com', ShopSetting::getValue('backup_auto_email'));
        $this->assertSame('45', ShopSetting::getValue('backup_retention_days'));
    }

    public function test_manual_backup_rejects_the_removed_s3_destination(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $backupCount = DatabaseBackup::query()->count();

        $this->actingAs($admin)
            ->post(route('backups.store'), ['destination' => 'S3'])
            ->assertSessionHasErrors('destination');

        $this->assertDatabaseCount('database_backups', $backupCount);
    }

    public function test_admin_can_trigger_adhoc_offsite_backup_with_email_attachment(): void
    {
        Mail::fake();

        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();

        $response = $this->actingAs($admin)
            ->post(route('backups.offsite-now'), [
                'channel' => 'email',
                'recipient_email' => 'admin-cloud@irepair.com',
            ]);

        $response->assertRedirect(route('backups.index'))
            ->assertSessionHas('status_message');

        $latestBackup = DatabaseBackup::query()->latest('id')->first();
        $this->assertNotNull($latestBackup);
        $this->assertSame('Off-site (Email)', $latestBackup->destination);

        Mail::assertSent(DatabaseBackupMail::class, function (DatabaseBackupMail $mail): bool {
            return $mail->hasTo('admin-cloud@irepair.com')
                && $mail->channel === 'email'
                && $mail->triggerSource === 'Manual Ad-hoc';
        });

        $this->assertTrue(
            SystemNotification::query()
                ->where('type', 'Backup')
                ->where('message', 'like', '%Off-site backup%')
                ->exists()
        );

        $this->assertSame('Success', ShopSetting::getValue('backup_last_status'));
        $this->assertSame('email', ShopSetting::getValue('backup_last_channel'));
    }

    public function test_artisan_backup_offsite_command_runs_scheduled_backup_and_prunes_expired(): void
    {
        Mail::fake();

        ShopSetting::setValue('backup_auto_enabled', '1');
        ShopSetting::setValue('backup_auto_channel', 'email');
        ShopSetting::setValue('backup_auto_email', 'scheduled-backup@irepair.com');
        ShopSetting::setValue('backup_retention_days', '14');

        $backupDir = storage_path('app/backups');
        if (! File::isDirectory($backupDir)) {
            File::makeDirectory($backupDir, 0755, true);
        }

        $expiredFilename = 'backup_20260101_000000_expired.sqlite';
        $expiredPath = $backupDir.'/'.$expiredFilename;
        File::put($expiredPath, 'old sqlite data');

        $expiredBackup = DatabaseBackup::query()->create([
            'name' => 'Expired Backup',
            'filename' => $expiredFilename,
            'destination' => 'Local',
            'size_label' => '1 KB',
        ]);
        $expiredBackup->timestamps = false;
        $expiredBackup->created_at = now()->subDays(30);
        $expiredBackup->updated_at = now()->subDays(30);
        $expiredBackup->save();

        $exitCode = Artisan::call('backup:offsite', ['--force' => true]);
        $this->assertSame(0, $exitCode);

        $this->assertDatabaseMissing('database_backups', ['id' => $expiredBackup->id]);
        $this->assertFalse(File::exists($expiredPath));

        Mail::assertSent(DatabaseBackupMail::class, function (DatabaseBackupMail $mail): bool {
            return $mail->hasTo('scheduled-backup@irepair.com');
        });
    }

    public function test_offsite_backup_fails_without_emailing_when_no_backup_email_is_set(): void
    {
        Mail::fake();
        ShopSetting::setValue('backup_auto_channel', 'email');
        ShopSetting::setValue('backup_auto_email', '');

        $result = app(BackupService::class)->runOffsiteBackup();

        $this->assertFalse($result['success']);
        $this->assertSame('Failed', ShopSetting::getValue('backup_last_status'));
        Mail::assertNothingSent();
    }

    public function test_admin_can_download_database_backup_file(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();

        $backupService = app(BackupService::class);
        $backup = $backupService->createBackup('Local', $admin);

        $response = $this->actingAs($admin)
            ->get(route('backups.download', $backup))
            ->assertOk();

        $response->assertHeader('content-disposition');
        $this->assertStringContainsString($backup->filename, (string) $response->headers->get('content-disposition'));
    }

    public function test_restore_reports_failure_instead_of_success_when_nothing_can_be_restored(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $incompatible = app(BackupService::class)->createBackup('Local', $admin);
        $missing = DatabaseBackup::query()->create(['name' => 'Lost backup', 'filename' => 'backup_missing_file.sqlite', 'destination' => 'Local', 'size_label' => '1 KB']);
        $backupCount = DatabaseBackup::query()->count();

        $this->actingAs($admin)->post(route('backups.restore', $missing))
            ->assertSessionHasErrors(['backup' => 'The file for Lost backup is missing. Nothing was restored.']);
        $this->post(route('backups.restore', $incompatible))
            ->assertSessionHasErrors('backup')
            ->assertSessionMissing('status_message');

        $this->assertSame($backupCount, DatabaseBackup::query()->count());
        $this->assertFalse(AuditLog::query()->where('action_text', 'like', 'Database restored%')->exists());
        File::delete(storage_path('app/backups/'.$incompatible->filename));
    }

    public function test_database_backup_mailable_renders_plain_professional_email_with_attachment(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $backupService = app(BackupService::class);
        $backup = $backupService->createBackup('Off-site (Email)', $admin);
        $filePath = storage_path('app/backups/'.$backup->filename);

        $mailable = new DatabaseBackupMail(
            backup: $backup,
            filePath: $filePath,
            triggerSource: 'Automated Daily Schedule',
            channel: 'email',
            actorName: 'Scheduled Automator',
        );

        $mailable->assertHasSubject("iRepair Gadget Service Center — Automated Database Off-Site Backup ({$backup->name})");

        $html = $mailable->render();
        $this->assertStringContainsString('Automated Database Off-Site Backup', $html);
        $this->assertStringContainsString($backup->name, $html);
        $this->assertStringContainsString($backup->filename, $html);
        $this->assertStringContainsString('Restoration Instructions', $html);

        $attachments = $mailable->attachments();
        $this->assertNotEmpty($attachments);
    }

    public function test_users_page_displays_view_edit_and_delete_actions_for_staff(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();

        $response = $this->actingAs($admin)
            ->get(route('users.index'))
            ->assertOk();

        $response->assertSee('Staff directory')
            ->assertSee('View')
            ->assertSee('Edit')
            ->assertSee('Delete')
            ->assertSee('(you)');
    }

    public function test_admin_can_update_user_details_and_role(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $targetUser = User::query()->where('email', 'lea@irepair.com')->firstOrFail();

        $response = $this->actingAs($admin)
            ->put(route('users.update', $targetUser), [
                'name' => 'Lea Ramos Senior',
                'email' => 'lea.senior@irepair.com',
                'role' => 'Shop Manager',
                'contact_number' => '0917-111-2233',
                'specialty' => 'Hardware Specialist',
                'is_active' => '1',
            ]);

        $response->assertRedirect(route('users.index'))
            ->assertSessionHas('status_message');

        $targetUser->refresh();
        $this->assertSame('Lea Ramos Senior', $targetUser->name);
        $this->assertSame('lea.senior@irepair.com', $targetUser->email);
        $this->assertSame('Shop Manager', $targetUser->role);
        $this->assertSame('0917-111-2233', $targetUser->contact_number);
        $this->assertSame('Hardware Specialist', $targetUser->specialty);
        $this->assertTrue($targetUser->is_active);
    }

    public function test_admin_can_delete_staff_user_but_cannot_delete_self(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();

        // 1. Cannot delete self
        $selfDeleteResponse = $this->actingAs($admin)
            ->delete(route('users.destroy', $admin));

        $selfDeleteResponse->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $admin->id]);

        // 2. Can delete another staff user
        $tempUser = User::query()->create([
            'name' => 'Temporary Staff',
            'email' => 'temp.staff@irepair.com',
            'role' => 'Cashier',
            'password' => 'password',
            'is_active' => true,
        ]);

        $deleteResponse = $this->actingAs($admin)
            ->delete(route('users.destroy', $tempUser));

        $deleteResponse->assertRedirect(route('users.index'))
            ->assertSessionHas('status_message');
        $this->assertSoftDeleted('users', ['id' => $tempUser->id]);
    }

    public function test_shop_logo_favicon_is_present_on_disk_and_linked_in_layouts(): void
    {
        $this->assertFileExists(public_path('favicon.ico'));
        $this->assertGreaterThan(0, filesize(public_path('favicon.ico')));
        $this->assertFileExists(public_path('favicon-32x32.png'));
        $this->assertFileExists(public_path('apple-touch-icon.png'));

        // Check staff layout
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $staffResponse = $this->actingAs($admin)->get(route('dashboard'));
        $staffResponse->assertOk()
            ->assertSee('favicon.ico')
            ->assertSee('favicon-32x32.png')
            ->assertSee('apple-touch-icon.png');

        // Check customer portal layout
        $portalResponse = $this->get(route('portal.track'));
        $portalResponse->assertOk()
            ->assertSee('favicon.ico');

        // Check login page
        auth()->logout();
        $loginResponse = $this->get(route('login'));
        $loginResponse->assertOk()
            ->assertSee('favicon.ico');
    }

    public function test_photo_upload_and_view_photo_route(): void
    {
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $ticket = RepairTicket::query()->where('ticket_number', 'RS-2041')->firstOrFail();

        $file = UploadedFile::fake()->image('workbench.jpg', 640, 480);

        $response = $this->actingAs($tech)->post(route('repairs.photos.store', $ticket), [
            'stage' => 'during',
            'photo' => $file,
        ]);

        $response->assertRedirect();

        $photo = $ticket->photos()->where('stage', 'during')->first();
        $this->assertNotNull($photo);
        $this->assertStringContainsString('repair-photos', $photo->file_path);

        // View photo route should return 200 with image/jpeg
        $viewResponse = $this->get(route('repairs.photos.view', $photo->id));
        $viewResponse->assertOk();
        $this->assertStringContainsString('image/', (string) $viewResponse->headers->get('Content-Type'));

        // If file does not exist, viewPhoto should return fallback SVG
        $fakePhoto = RepairTicketPhoto::query()->create([
            'repair_ticket_id' => $ticket->id,
            'stage' => 'after',
            'file_path' => '/storage/repair-photos/non_existent_file_9999.jpg',
            'caption' => 'Missing Photo Test',
            'uploaded_by' => $tech->id,
        ]);

        $fallbackResponse = $this->get(route('repairs.photos.view', $fakePhoto->id));
        $fallbackResponse->assertOk();
        $this->assertSame('image/svg+xml', $fallbackResponse->headers->get('Content-Type'));
        $this->assertStringContainsString('Missing Photo Test', $fallbackResponse->getContent());
    }

    public function test_technician_can_delete_individual_repair_photo(): void
    {
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $ticket = RepairTicket::query()->where('ticket_number', 'RS-2041')->firstOrFail();

        $file = UploadedFile::fake()->image('before_inspection.jpg', 640, 480);
        $this->actingAs($tech)->post(route('repairs.photos.store', $ticket), [
            'stage' => 'before_front',
            'photo' => $file,
        ])->assertRedirect();

        $photo = $ticket->photos()->where('stage', 'before_front')->firstOrFail();

        // 1. Unauthenticated cannot delete
        auth()->logout();
        $this->delete(route('repairs.photos.destroy', [$ticket, $photo]))
            ->assertRedirect(route('login'));

        // 2. Technician deletes individual photo
        $deleteResponse = $this->actingAs($tech)
            ->delete(route('repairs.photos.destroy', [$ticket, $photo]));

        $deleteResponse->assertRedirect()
            ->assertSessionHas('status_message', 'Repair photo deleted.');

        $this->assertDatabaseMissing('repair_ticket_photos', ['id' => $photo->id]);

        // 3. Deleting cross-ticket photo returns 404
        $otherTicket = RepairTicket::query()->where('ticket_number', '!=', 'RS-2041')->firstOrFail();
        $newPhoto = RepairTicketPhoto::query()->create([
            'repair_ticket_id' => $ticket->id,
            'stage' => 'after',
            'file_path' => '/storage/repair-photos/test.jpg',
            'uploaded_by' => $tech->id,
        ]);

        $this->actingAs($tech)
            ->delete(route('repairs.photos.destroy', [$otherTicket, $newPhoto]))
            ->assertNotFound();
    }

    public function test_workbench_renders_ticket_with_warranty(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $ticket = RepairTicket::query()->whereHas('warranty')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('repairs.show', $ticket))
            ->assertOk()
            ->assertSee($ticket->ticket_number);
    }
}

<?php

namespace Tests\Feature;

use App\Mail\CustomerReplyMail;
use App\Mail\DatabaseBackupMail;
use App\Mail\InquiryConvertedMail;
use App\Mail\InquiryOtpMail;
use App\Mail\InquiryReplyMail;
use App\Mail\InquirySubmittedMail;
use App\Mail\LowStockAlertMail;
use App\Mail\PaymentReceiptMail;
use App\Mail\RepairOrderUpdateMail;
use App\Mail\RepairStatusUpdatedMail;
use App\Mail\TestEmailMail;
use App\Models\Customer;
use App\Models\CustomerMessage;
use App\Models\DatabaseBackup;
use App\Models\Device;
use App\Models\Inquiry;
use App\Models\InquiryMessage;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\RepairOrder;
use App\Models\RepairTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EmailTemplatesCleanupTest extends TestCase
{
    use RefreshDatabase;

    public function test_smtp_test_email_renders_clean_format_and_only_sends_to_authenticated_staff_user(): void
    {
        Mail::fake();

        $admin = User::factory()->create([
            'name' => 'Marco Reyes',
            'email' => 'marco@irepair.com',
            'role' => 'Administrator',
            'is_active' => true,
        ]);

        // Even if a request passes a customer email, it must only deliver to the signed-in admin
        $this->actingAs($admin)->post(route('settings.test-email'), [
            'test_email' => 'customer@example.com',
            'mail_mailer' => 'smtp',
            'mail_host' => 'smtp.gmail.com',
            'mail_port' => '587',
            'mail_encryption' => 'tls',
        ])->assertRedirect(route('settings.index'));

        Mail::assertSent(TestEmailMail::class, static function (TestEmailMail $mail) use ($admin): bool {
            return $mail->hasTo($admin->email) && ! $mail->hasTo('customer@example.com');
        });

        $mailable = new TestEmailMail(
            actorName: 'Marco Reyes',
            shopName: 'iRepair Gadget Service Center',
            mailDriver: 'smtp',
            host: 'smtp.gmail.com',
        );

        $mailable->assertHasSubject('Test email: email settings are working');
        $mailable->assertSeeInHtml('Email settings verified');
        $mailable->assertSeeInHtml('Hello Marco,');
        $mailable->assertSeeInHtml('Outgoing email is working. Inquiry replies and repair status updates will be sent to customers from this address.');
        $mailable->assertSeeInHtml('Gmail (SMTP)');
        $mailable->assertSeeInHtml('Marco Reyes');
        $mailable->assertSeeInHtml('(PHT)');
        $mailable->assertSeeInHtml('This is a test message from Settings');
        $mailable->assertSeeInHtml('irepair-logo.jpg');
        $mailable->assertSeeInHtml('2nd Floor, Padama Building, RH7 Sinsuat Avenue, Cotabato City');
        $mailable->assertSeeInHtml('0976 066 6634 · 0927 838 2900');
        $mailable->assertSeeInHtml('This is an automated message from iRepairLink.');
        $mailable->assertDontSeeInHtml('smtp.gmail.com');
        $mailable->assertDontSeeInHtml('Regards,');
        $mailable->assertDontSeeInHtml('PST');

        $mailable->assertSeeInText('Hello Marco,');
        $mailable->assertSeeInText('Gmail (SMTP)');
        $mailable->assertSeeInText('(PHT)');
        $mailable->assertSeeInText('This is an automated message from iRepairLink.');
        $mailable->assertDontSeeInText('smtp.gmail.com');
        $mailable->assertDontSeeInText('Regards,');
    }

    public function test_all_customer_and_staff_emails_use_shared_layout_without_regards_or_pst(): void
    {
        $admin = User::factory()->create(['name' => 'Marco Reyes', 'role' => 'Administrator', 'is_active' => true]);

        $customer = Customer::query()->create([
            'name' => 'Ana Santos',
            'mobile' => '09171234567',
            'email' => 'ana@example.com',
        ]);
        $device = Device::query()->create([
            'customer_id' => $customer->id,
            'type' => 'Phone',
            'brand_model' => 'Samsung Galaxy A54',
        ]);
        $order = RepairOrder::begin($customer, $admin);
        $ticket = RepairTicket::query()->create([
            'repair_order_id' => $order->id,
            'ticket_number' => 'JOB-2026-4001',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'problem_description' => 'Cracked screen',
            'status' => RepairTicket::STATUS_READY_FOR_PICKUP,
        ]);
        $customerMessage = CustomerMessage::query()->create([
            'repair_ticket_id' => $ticket->id,
            'sender_type' => 'staff',
            'sender_name' => 'Marco Reyes',
            'body' => 'Your phone is ready for pickup.',
        ]);
        $invoice = Invoice::query()->create([
            'invoice_number' => 'INV-2026-4001',
            'repair_ticket_id' => $ticket->id,
            'customer_id' => $customer->id,
            'subtotal' => 2500,
            'discount' => 0,
            'total_due' => 2500,
            'amount_received' => 2500,
            'change_given' => 0,
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
            'paid_at' => now(),
        ]);
        $inquiry = Inquiry::query()->create([
            'reference_number' => 'INQ-2026-4001',
            'customer_name' => 'Ana Santos',
            'customer_email' => 'ana@example.com',
            'customer_phone' => '09171234567',
            'device_type' => 'Phone',
            'device_brand' => 'Samsung',
            'device_model' => 'Galaxy A54',
            'issue_category' => 'LCD / Screen Problem',
            'problem_description' => 'Cracked screen',
            'status' => Inquiry::STATUS_NEW,
            'access_token_hash' => hash('sha256', 'test-token-4001'),
        ]);
        $inquiryMessage = InquiryMessage::query()->create([
            'inquiry_id' => $inquiry->id,
            'sender_type' => 'staff',
            'sender_name' => 'Marco Reyes',
            'message' => 'We have the LCD in stock.',
        ]);
        $part = Part::query()->create([
            'code' => 'P-TEST-01',
            'name' => 'LCD Galaxy A54',
            'stock_quantity' => 1,
            'reorder_level' => 2,
            'unit_price' => 2000,
        ]);
        $backup = DatabaseBackup::query()->create([
            'name' => 'Backup 1',
            'filename' => 'backup_test.sqlite',
            'destination' => 'Local',
            'size_label' => '120 KB',
            'created_by' => $admin->id,
        ]);

        $mailables = [
            new InquirySubmittedMail($inquiry, 'https://irepairs.shop/inquiry/c/test'),
            new InquiryReplyMail($inquiry, $inquiryMessage, 'https://irepairs.shop/inquiry/c/test'),
            new InquiryOtpMail($inquiry, '123456'),
            new InquiryConvertedMail($inquiry, $ticket, 'https://irepairs.shop/inquiry/c/test'),
            new CustomerReplyMail($ticket, $customerMessage),
            new RepairStatusUpdatedMail($ticket),
            new RepairOrderUpdateMail($order, 'Your repair is ready', 'All devices are ready for pickup.', ['Samsung Galaxy A54']),
            new PaymentReceiptMail($invoice),
            new LowStockAlertMail($part),
            new DatabaseBackupMail($backup, '/tmp/non-existent.sqlite'),
        ];

        foreach ($mailables as $mailable) {
            $mailable->assertSeeInHtml('irepair-logo.jpg');
            $mailable->assertSeeInHtml('iRepair Gadget Service Center');
            $mailable->assertSeeInHtml('This is an automated message from iRepairLink.');
            $mailable->assertDontSeeInHtml('Regards,');
            $mailable->assertDontSeeInHtml('PST');

            $mailable->assertSeeInText('This is an automated message from iRepairLink.');
            $mailable->assertDontSeeInText('Regards,');
            $mailable->assertDontSeeInText('PST');
        }
    }

    public function test_plain_text_emails_show_names_and_links_without_html_entities(): void
    {
        $admin = User::factory()->create(['role' => 'Administrator', 'is_active' => true]);
        $customer = Customer::query()->create([
            'name' => "Ana D'Souza & Sons",
            'mobile' => '09171234568',
            'email' => 'ana.dsouza@example.com',
        ]);
        $device = Device::query()->create([
            'customer_id' => $customer->id,
            'type' => 'Phone',
            'brand_model' => 'Samsung Galaxy A54',
        ]);
        $order = RepairOrder::begin($customer, $admin);
        $ticket = RepairTicket::query()->create([
            'repair_order_id' => $order->id,
            'ticket_number' => 'JOB-2026-4002',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'problem_description' => 'Cracked screen',
            'status' => RepairTicket::STATUS_IN_PROGRESS,
        ]);
        $trackUrl = route('portal.track', ['ref' => $ticket->trackingReference(), 'device' => $ticket->id]);

        (new RepairStatusUpdatedMail($ticket))
            ->assertSeeInText("Dear Ana D'Souza & Sons,")
            ->assertSeeInText($trackUrl)
            ->assertDontSeeInText('&amp;')
            ->assertDontSeeInText('&#039;');
    }
}

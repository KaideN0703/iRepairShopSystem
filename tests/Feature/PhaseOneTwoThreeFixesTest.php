<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerReview;
use App\Models\Device;
use App\Models\Inquiry;
use App\Models\Part;
use App\Models\RepairOrder;
use App\Models\RepairQuotation;
use App\Models\RepairTicket;
use App\Models\StockMovement;
use App\Models\SystemNotification;
use App\Models\User;
use App\Services\InquiryService;
use App\Services\ReportAnalyticsService;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Logout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PhaseOneTwoThreeFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_report_export_link_downloads_exactly_the_filtered_preview(): void
    {
        $admin = User::factory()->create(['role' => 'Administrator', 'is_active' => true]);
        $filters = ['tab' => 'Repairs', 'period' => '3m', 'q' => 'missing device'];

        $page = $this->actingAs($admin)->get(route('reports.index', $filters))->assertOk();
        $page->assertSee(route('reports.export', $filters));
        $this->assertCount(0, $page->viewData('reportData')['rows']);

        $download = $this->get(route('reports.export', $filters))->assertOk();
        $this->assertSame($page->viewData('csvPreview'), $download->streamedContent());
    }

    public function test_reports_csv_injection_neutralization_live_analytics_net_best_sellers_and_filtered_export_audit(): void
    {
        $admin = User::factory()->create(['role' => 'Administrator', 'is_active' => true]);

        /** @var ReportAnalyticsService $reports */
        $reports = app(ReportAnalyticsService::class);

        // CSV formula neutralization
        $csv = $reports->toCsv(['Name', 'Formula'], [['=CMD()', '+SUM(A1:A2)'], ['-2+3', '@evil']]);
        $this->assertStringContainsString("\"'=CMD()\"", $csv);
        $this->assertStringContainsString("\"'+SUM(A1:A2)\"", $csv);
        $this->assertStringContainsString("\"'-2+3\"", $csv);
        $this->assertStringContainsString("\"'@evil\"", $csv);

        // Best-selling parts nets returned against used
        $part = Part::query()->create([
            'code' => 'TEST-NET-01',
            'name' => 'OLED Screen Test',
            'category' => Part::CATEGORY_LCD,
            'stock_quantity' => 10,
            'reorder_level' => 2,
            'cost_price' => 1000,
            'unit_price' => 1500,
        ]);

        StockMovement::query()->create([
            'part_id' => $part->id,
            'part_name' => $part->name,
            'type' => StockMovement::TYPE_USED,
            'quantity' => 5,
            'ticket_number' => 'JOB-2026-0001',
        ]);
        StockMovement::query()->create([
            'part_id' => $part->id,
            'part_name' => $part->name,
            'type' => StockMovement::TYPE_RETURNED,
            'quantity' => 2,
            'ticket_number' => 'JOB-2026-0001',
        ]);

        $bestSelling = $reports->buildReportTab('Best-selling parts');
        $this->assertSame(3, $bestSelling['tiles'][1]['n']);

        // Analytics report computes live Q1-Q4 without hardcoded 125/142/175/442/64/61
        $analytics = $reports->buildReportTab('Analytics');
        $q1Row = collect($analytics['rows'])->firstWhere(0, 'Q1');
        $this->assertSame('0.00', $q1Row[1]);

        // Filtered CSV export respects q parameter and logs AuditLog
        $response = $this->actingAs($admin)->get(route('reports.export', [
            'tab' => 'Inventory',
            'q' => 'TEST-NET-01',
        ]));
        $response->assertOk();
        $content = $response->streamedContent();
        $this->assertStringContainsString('TEST-NET-01', $content);

        $this->assertTrue(
            AuditLog::query()->where('category', 'system')->where('action_text', 'like', '%Exported Inventory report CSV%')->exists()
        );
    }

    public function test_review_moderation_hides_prevents_customer_self_unhide_and_restores(): void
    {
        $manager = User::factory()->create(['role' => 'Shop Manager', 'is_active' => true]);
        $tech = User::factory()->create(['role' => 'Technician', 'is_active' => true]);

        $customer = Customer::query()->create([
            'name' => 'Review Customer',
            'mobile' => '09171112233',
            'email' => 'review.customer@example.com',
        ]);
        $device = Device::query()->create([
            'customer_id' => $customer->id,
            'type' => 'Phone',
            'brand_model' => 'iPhone 13',
        ]);
        $order = RepairOrder::begin($customer, $tech);
        $ticket = RepairTicket::query()->create([
            'repair_order_id' => $order->id,
            'ticket_number' => 'JOB-2026-8801',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'problem_description' => 'Cracked display',
            'status' => RepairTicket::STATUS_RELEASED,
            'released_at' => now(),
        ]);

        $review = CustomerReview::query()->create([
            'customer_id' => $customer->id,
            'repair_ticket_id' => $ticket->id,
            'rating' => 5,
            'feedback' => 'Great repair!',
            'publication_consent' => true,
            'status' => CustomerReview::STATUS_PUBLISHED,
        ]);

        // Technician cannot moderate
        $this->actingAs($tech)->patch(route('reviews.moderate', $review), [
            'action' => 'hide',
            'moderation_reason' => 'Spam',
        ])->assertForbidden();

        // Manager hides review
        $this->actingAs($manager)->patch(route('reviews.moderate', $review), [
            'action' => 'hide',
            'moderation_reason' => 'Spam',
        ])->assertRedirect();

        $review->refresh();
        $this->assertSame(CustomerReview::STATUS_HIDDEN, $review->status);
        $this->assertSame('Spam', $review->moderation_reason);
        $this->assertFalse($review->isPubliclyVisible());

        // Customer updating their hidden review cannot self-unhide it
        auth()->logout();
        $this->get(route('portal.track', ['ref' => $order->reference_number]))->assertOk();
        $this->patch(route('portal.reviews.update', $review), [
            'ref' => $order->reference_number,
            'rating' => 5,
            'feedback' => 'Edited feedback trying to self-unhide',
            'publication_consent' => 1,
        ])->assertRedirect();

        $review->refresh();
        $this->assertSame(CustomerReview::STATUS_HIDDEN, $review->status);
        $this->assertSame('Spam', $review->moderation_reason);

        // Manager restores review
        $this->actingAs($manager)->patch(route('reviews.moderate', $review), [
            'action' => 'restore',
        ])->assertRedirect();

        $review->refresh();
        $this->assertSame(CustomerReview::STATUS_PUBLISHED, $review->status);
        $this->assertTrue($review->isPubliclyVisible());
    }

    public function test_customer_mobile_normalization_deduplication_and_secondary_address_preservation(): void
    {
        $admin = User::factory()->create(['role' => 'Administrator', 'is_active' => true]);

        $c1 = Customer::query()->create([
            'name' => 'Ana Santos',
            'mobile' => '0917-555-8899',
            'email' => 'ana@example.com',
            'address' => 'Primary St, Cotabato City',
        ]);
        $c1->syncAddresses([
            ['label' => 'Primary', 'address' => 'Primary St, Cotabato City', 'is_primary' => true],
            ['label' => 'Office', 'address' => 'Office Ave, Cotabato City', 'is_primary' => false],
        ]);
        $this->assertSame('639175558899', $c1->mobile_normalized);

        // Creating with +63 format reuses existing customer instead of duplicating
        $this->actingAs($admin)->post(route('customers.store'), [
            'name' => 'Ana Duplicate',
            'mobile' => '+63 917 555 8899',
            'email' => 'different@example.com',
        ])->assertRedirect(route('repairs.create', ['customer_id' => $c1->id]));

        $this->assertSame(1, Customer::query()->count());

        // Creating a second distinct customer and attempting duplicate update fails validation
        $c2 = Customer::query()->create([
            'name' => 'Ben Cruz',
            'mobile' => '09181234567',
            'email' => 'ben@example.com',
        ]);

        $this->actingAs($admin)->patch(route('customers.update', $c2), [
            'name' => 'Ben Cruz',
            'mobile' => '+639175558899',
            'email' => 'ben@example.com',
        ])->assertSessionHasErrors('mobile');

        // Updating c1's primary address preserves secondary "Office" address
        $this->actingAs($admin)->patch(route('customers.update', $c1), [
            'name' => 'Ana Santos Updated',
            'mobile' => '0917-555-8899',
            'email' => 'ana@example.com',
            'address' => 'New Primary St, Cotabato City',
        ])->assertSessionHasNoErrors();

        $c1->refresh();
        $this->assertSame(2, $c1->addresses()->count());
        $this->assertTrue($c1->addresses()->where('address', 'Office Ave, Cotabato City')->exists());
    }

    public function test_inquiry_otp_lockout_token_expiry_and_closed_status_guard(): void
    {
        $admin = User::factory()->create(['role' => 'Administrator', 'is_active' => true]);

        /** @var InquiryService $inquiryService */
        $inquiryService = app(InquiryService::class);

        $created = $inquiryService->createInquiry([
            'name' => 'Juan Inquiry',
            'email' => 'juan.inq@example.com',
            'phone' => '09172223344',
            'device_type' => 'Laptop',
            'device_brand' => 'Lenovo',
            'device_model' => 'ThinkPad T14',
            'issue_category' => 'Battery / Power Issue',
            'problem_description' => 'Laptop does not power on even with charger plugged in.',
        ]);

        $inquiry = $created['inquiry'];
        $token = $created['plain_token'];
        $this->assertNotNull($inquiry->access_token_expires_at);
        $this->assertNotNull($inquiryService->findByToken($token));

        // 5 failed OTP attempts invalidate the OTP
        $inquiryService->requestOtp($inquiry->reference_number, $inquiry->customer_email);
        $inquiry->refresh();
        $this->assertNotNull($inquiry->otp_code_hash);

        for ($i = 0; $i < Inquiry::MAX_OTP_ATTEMPTS; $i++) {
            $this->assertNull($inquiryService->verifyOtp($inquiry->reference_number, $inquiry->customer_email, '000000'));
        }

        $inquiry->refresh();
        $this->assertNull($inquiry->otp_code_hash);
        $this->assertSame(Inquiry::MAX_OTP_ATTEMPTS, $inquiry->otp_attempts);

        // Closing inquiry prevents customer/staff replies from silently reopening it
        $inquiryService->changeStatus($inquiry, Inquiry::STATUS_CLOSED, $admin);
        $inquiry->refresh();
        $this->assertSame(Inquiry::STATUS_CLOSED, $inquiry->status);

        $inquiryService->addCustomerMessage($inquiry, 'Just checking one more thing.');
        $this->assertSame(Inquiry::STATUS_CLOSED, $inquiry->fresh()->status);

        $inquiryService->addStaffMessage($inquiry->fresh(), $admin, 'Closing note from staff.');
        $this->assertSame(Inquiry::STATUS_CLOSED, $inquiry->fresh()->status);

        // Expired token is rejected
        $inquiry->update(['access_token_expires_at' => now()->subMinute()]);
        $this->assertNull($inquiryService->findByToken($token));

        // Staff inquiries inbox displays filter pills and Close/Reopen UI
        $this->actingAs($admin)
            ->get(route('inquiries.index', ['inquiry' => $inquiry->id]))
            ->assertOk()
            ->assertSee('Filter inquiries by status')
            ->assertSee('Reopen Inquiry');
    }

    public function test_user_soft_delete_blocks_active_repairs_and_preserves_history(): void
    {
        $admin = User::factory()->create(['role' => 'Administrator', 'is_active' => true]);
        $tech = User::factory()->create(['role' => 'Technician', 'is_active' => true]);

        $customer = Customer::query()->create([
            'name' => 'SoftDelete Client',
            'mobile' => '09173334455',
            'email' => 'softdelete@example.com',
        ]);
        $device = Device::query()->create([
            'customer_id' => $customer->id,
            'type' => 'Phone',
            'brand_model' => 'Pixel 8',
        ]);
        $ticket = RepairTicket::query()->create([
            'ticket_number' => 'JOB-2026-9901',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'technician_id' => $tech->id,
            'problem_description' => 'No audio',
            'status' => RepairTicket::STATUS_IN_PROGRESS,
        ]);

        // Blocked while assigned to active repair
        $this->actingAs($admin)
            ->delete(route('users.destroy', $tech))
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('error_message');

        $this->assertNull($tech->fresh()->deleted_at);

        // Once released, user can be archived (soft-deleted) preserving ticket technician_id
        $ticket->update(['status' => RepairTicket::STATUS_RELEASED, 'released_at' => now()]);

        $this->actingAs($admin)
            ->delete(route('users.destroy', $tech))
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('status_message');

        $this->assertSoftDeleted('users', ['id' => $tech->id]);
        $this->assertSame($tech->id, $ticket->fresh()->technician_id);
    }

    public function test_per_user_notification_read_state_and_auth_audit_listeners(): void
    {
        $admin = User::factory()->create(['role' => 'Administrator', 'is_active' => true]);
        $manager = User::factory()->create(['role' => 'Shop Manager', 'is_active' => true]);

        $notif = SystemNotification::query()->create([
            'type' => 'Customer Inquiry',
            'channel' => 'Portal',
            'message' => 'New inquiry alert for testing per-user read state.',
            'is_read' => false,
        ]);

        // Both start with 1 unread
        $this->assertSame(1, SystemNotification::query()->visibleTo($admin)->unreadFor($admin)->count());
        $this->assertSame(1, SystemNotification::query()->visibleTo($manager)->unreadFor($manager)->count());

        // Admin marks all read -> Manager STILL sees it unread!
        $this->actingAs($admin)->post(route('notifications.read-all'))->assertRedirect();

        $this->assertSame(0, SystemNotification::query()->visibleTo($admin)->unreadFor($admin)->count());
        $this->assertSame(1, SystemNotification::query()->visibleTo($manager)->unreadFor($manager)->count());
        $this->assertTrue($notif->fresh()->isReadBy($admin));
        $this->assertFalse($notif->fresh()->isReadBy($manager));

        // Failed login and Logout events record audit trail entries
        event(new Failed('web', null, ['email' => 'intruder@example.com', 'password' => 'wrong']));
        event(new Logout('web', $admin));

        $this->assertTrue(
            AuditLog::query()->where('category', 'login')->where('action_text', 'like', 'Failed sign-in attempt%')->exists()
        );
        $this->assertTrue(
            AuditLog::query()->where('category', 'login')->where('action_text', 'Signed out')->exists()
        );

        // Login history audit page renders failed attempts and IP column
        $this->actingAs($admin)
            ->get(route('audit.index', ['tab' => 'Login history']))
            ->assertOk()
            ->assertSee('Failed attempts')
            ->assertSee('IP address')
            ->assertSee('intruder@example.com');
    }

    public function test_order_receipt_has_qr_and_portal_shows_pending_approval_banner(): void
    {
        $admin = User::factory()->create(['role' => 'Administrator', 'is_active' => true]);
        $customer = Customer::query()->create([
            'name' => 'Portal Banner Customer',
            'mobile' => '09174445566',
            'email' => 'banner@example.com',
        ]);
        $device = Device::query()->create([
            'customer_id' => $customer->id,
            'type' => 'Phone',
            'brand_model' => 'iPhone 15',
        ]);
        $order = RepairOrder::begin($customer, $admin);
        $ticket = RepairTicket::query()->create([
            'repair_order_id' => $order->id,
            'ticket_number' => 'JOB-2026-7701',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'problem_description' => 'Broken charging port',
            'status' => RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL,
            'quotation_status' => 'Pending',
        ]);
        RepairQuotation::query()->create([
            'repair_ticket_id' => $ticket->id,
            'version' => 1,
            'identified_problem' => 'Damaged USB-C port',
            'recommended_repair' => 'Replace USB-C charging port flex',
            'parts_cost' => 1000,
            'labor_cost' => 500,
            'estimated_total' => 1500,
            'approval_status' => 'Pending',
            'created_by_user_id' => $admin->id,
        ]);

        // Intake receipt shows inline QR SVG and back link
        $this->actingAs($admin)
            ->get(route('repair-orders.receipt', $order))
            ->assertOk()
            ->assertSee('Scan to track status')
            ->assertSee('Back to repair order');

        // Customer portal shows above-the-fold pending approval CTA & order summary
        auth()->logout();
        $this->get(route('portal.track', ['ref' => $order->reference_number]))
            ->assertOk()
            ->assertSee('Review estimate')
            ->assertSee('Approve estimate')
            ->assertSee('Order payment summary');
    }

    public function test_inquiry_form_has_single_device_type_and_conditional_other_issue_field(): void
    {
        // Landing page renders only one Device type select and conditional Other issue field without Problem description
        $landing = $this->get(route('home'))->assertOk();
        $this->assertSame(1, substr_count($landing->getContent(), 'for="device_type"'));
        $landing->assertDontSee('Problem description*');
        $landing->assertSee('Specify other issue*');

        // Standard issue category succeeds without a separate problem description
        $standard = $this->postJson(route('portal.inquiries.store'), [
            'name' => 'Maria Clara',
            'email' => 'maria.clara@example.com',
            'phone' => '09171239876',
            'device_type' => 'Phone',
            'device_brand' => 'Samsung',
            'device_model' => 'Galaxy A15',
            'issue_category' => 'LCD / Screen Problem',
        ]);
        $standard->assertCreated();
        $this->assertDatabaseHas('inquiries', [
            'customer_email' => 'maria.clara@example.com',
            'issue_category' => 'LCD / Screen Problem',
            'problem_description' => 'LCD / Screen Problem',
        ]);

        // Selecting Other Concern requires specifying the other issue
        $missingOther = $this->postJson(route('portal.inquiries.store'), [
            'name' => 'Jose Rizal',
            'email' => 'jose.rizal@example.com',
            'phone' => '09171234567',
            'device_type' => 'Phone',
            'device_brand' => 'Apple',
            'device_model' => 'iPhone 13',
            'issue_category' => 'Other Concern',
        ]);
        $missingOther->assertUnprocessable()->assertJsonValidationErrors('problem_description');

        // Selecting Other Concern with other_issue succeeds and stores it cleanly
        $withOther = $this->postJson(route('portal.inquiries.store'), [
            'name' => 'Jose Rizal',
            'email' => 'jose.rizal@example.com',
            'phone' => '09171234567',
            'device_type' => 'Phone',
            'device_brand' => 'Apple',
            'device_model' => 'iPhone 13',
            'issue_category' => 'Other Concern',
            'other_issue' => 'Rear camera lens fogs up and mic is muffled',
        ]);
        $withOther->assertCreated();
        $this->assertDatabaseHas('inquiries', [
            'customer_email' => 'jose.rizal@example.com',
            'issue_category' => 'Other Concern',
            'problem_description' => 'Rear camera lens fogs up and mic is muffled',
        ]);
    }
}

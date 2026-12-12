<?php

namespace Tests\Feature;

use App\Mail\InquiryConvertedMail;
use App\Mail\RepairOrderUpdateMail;
use App\Models\Customer;
use App\Models\Inquiry;
use App\Models\RepairOrder;
use App\Models\RepairTicket;
use App\Models\RolePermission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class InquiryIntakeCustomerResolutionTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_and_technician_open_the_same_inquiry_without_automatically_loading_conflicting_contacts(): void
    {
        $savedCustomer = Customer::factory()->create([
            'name' => 'Same Name',
            'email' => 'same-email@example.test',
            'mobile' => '09170001001',
        ]);
        $inquiry = $this->inquiry([
            'customer_id' => $savedCustomer->id,
            'customer_name' => $savedCustomer->name,
            'customer_email' => $savedCustomer->email,
            'customer_phone' => '09170001002',
        ]);

        $selections = [];
        foreach (['Administrator', 'Technician'] as $role) {
            $staff = User::factory()->create(['role' => $role]);
            $response = $this->actingAs($staff)->followingRedirects()
                ->get(route('inquiries.convert', $inquiry))->assertOk();
            $selections[$role] = $response->viewData('prefillCustomer')?->id;
        }

        $this->assertSame(['Administrator' => null, 'Technician' => null], $selections);
    }

    #[TestWith(['Administrator'])]
    #[TestWith(['Technician'])]
    public function test_same_names_without_contact_matches_start_a_new_customer_and_prefill_the_inquiry(string $role): void
    {
        Mail::fake();
        $staff = User::factory()->create(['role' => $role]);
        Customer::factory()->create(['name' => 'Inquiry Customer', 'email' => 'one@example.test', 'mobile' => '09170001001']);
        Customer::factory()->create(['name' => 'Inquiry Customer', 'email' => 'two@example.test', 'mobile' => '09170001002']);
        $submission = $this->postJson(route('portal.inquiries.store'), [
            'name' => 'Inquiry Customer',
            'email' => 'inquiry@example.test',
            'phone' => '09170001003',
            'address' => '34 Mabini Street',
            'device_type' => 'Tablet',
            'device_brand' => 'Apple',
            'device_model' => 'iPad Air',
            'issue_category' => 'Replace',
            'problem_description' => 'Display is cracked.',
        ])->assertCreated();
        $inquiry = Inquiry::query()->where('reference_number', $submission->json('reference_number'))->sole();
        $this->assertNull($inquiry->customer_id);

        $this->actingAs($staff)->get(route('repairs.create', ['inquiry_id' => $inquiry->id]))
            ->assertOk()
            ->assertViewHas('prefillCustomer', null)
            ->assertViewHas('initialAddress', ['formatted_address' => '34 Mabini Street'])
            ->assertSee('inquiry@example.test')
            ->assertSee('09170001003')
            ->assertSee('iPad Air')
            ->assertSee('Display is cracked.');
    }

    #[TestWith(['Administrator'])]
    #[TestWith(['Technician'])]
    public function test_returning_customer_is_selected_by_normalized_contact_and_cannot_be_overwritten_by_intake(string $role): void
    {
        Mail::fake();
        $staff = User::factory()->create(['role' => $role]);
        $customer = Customer::factory()->create([
            'name' => 'Inquiry Customer', 'email' => 'inquiry@example.test', 'mobile' => '+63 917 000 1003', 'address' => 'Saved address',
        ]);
        $inquiry = $this->inquiry(['customer_email' => 'INQUIRY@EXAMPLE.TEST', 'customer_address' => 'saved address']);
        $existing = ['customer_mode' => 'existing', 'customer_id' => $customer->id];

        $this->actingAs($staff)->get(route('repairs.create', ['inquiry_id' => $inquiry->id]))
            ->assertOk()->assertViewHas('prefillCustomer', fn (Customer $prefill): bool => $prefill->is($customer));

        $this->post(route('inquiries.convert.store', $inquiry), $this->registration($inquiry, [
            ...$existing, 'mobile' => '09171111111', 'email' => 'rewritten@example.test', 'address' => 'Rewritten address',
            'addresses' => [['address' => 'Rewritten address']],
        ]))->assertSessionHasNoErrors();

        $inquiry->refresh();
        $this->assertSame($customer->id, $inquiry->convertedRepair->customer_id);
        $this->assertDatabaseHas('customers', [
            'id' => $customer->id, 'mobile' => '+63 917 000 1003', 'email' => 'inquiry@example.test', 'address' => 'Saved address',
        ]);
        $this->assertSame(0, $customer->addresses()->count());
    }

    #[TestWith(['Administrator'])]
    #[TestWith(['Technician'])]
    public function test_conflicting_and_multiple_contact_matches_require_confirmation_and_allow_correction(string $role): void
    {
        Mail::fake();
        $staff = User::factory()->create(['role' => $role]);
        $linked = Customer::factory()->create([
            'name' => 'Inquiry Customer', 'email' => 'inquiry@example.test', 'mobile' => '09170001001',
        ]);
        $corrected = Customer::factory()->create([
            'name' => 'Inquiry Customer', 'email' => 'previous@example.test', 'mobile' => '09170001003',
        ]);
        $conversationToken = Str::random(48);
        $inquiry = $this->inquiry([
            'customer_id' => $linked->id,
            'access_token_hash' => hash('sha256', $conversationToken),
        ]);
        $existing = ['customer_mode' => 'existing', 'customer_id' => $corrected->id];
        $route = route('inquiries.convert.store', $inquiry);

        $this->actingAs($staff)->get(route('repairs.create', ['inquiry_id' => $inquiry->id]))
            ->assertOk()
            ->assertViewHas('inquiryCustomerReview', fn (array $review): bool => $review['verifiedId'] === null
                && $review['candidates']->modelKeys() === [$linked->id, $corrected->id]);
        $this->post($route, $this->registration($inquiry, $existing))
            ->assertSessionHasErrors('customer_id');
        $this->post($route, $this->registration($inquiry, ['confirmed_customer' => 'new']))
            ->assertSessionHasErrors(['email', 'mobile']);
        $this->assertNull($inquiry->fresh()->converted_repair_id);

        $this->post($route, $this->registration($inquiry, $existing + ['confirmed_customer' => (string) $corrected->id]))
            ->assertSessionHasNoErrors();

        $inquiry->refresh();
        $this->assertSame($corrected->id, $inquiry->customer_id);
        $this->assertSame($corrected->id, $inquiry->convertedRepair->repairOrder->customer_id);
        $this->assertSame('previous@example.test', $corrected->fresh()->email);
        $this->assertDatabaseCount('customers', 2);
        Mail::assertNotSent(InquiryConvertedMail::class);
        Mail::assertSent(RepairOrderUpdateMail::class, fn (RepairOrderUpdateMail $mail): bool => $mail->hasTo('previous@example.test'));
        $this->get(route('inquiry.conversation', ['token' => $conversationToken]))
            ->assertOk()->assertDontSee($inquiry->convertedRepair->trackingReference())
            ->assertSee('Repair created')->assertDontSee('>CONVERTED TO REPAIR<', false)
            ->assertSee('<input id="cust-att" name="attachment" type="file"', false);
    }

    #[TestWith(['Administrator', 'Technician'])]
    #[TestWith(['Technician', 'Administrator'])]
    public function test_incomplete_inquiry_is_completed_once_for_multiple_devices_and_one_tracking_reference(string $role, string $retryRole): void
    {
        Mail::fake();
        $staff = User::factory()->create(['role' => $role]);
        $retryingStaff = User::factory()->create(['role' => $retryRole]);
        $inquiry = $this->inquiry(['customer_email' => '', 'customer_phone' => '', 'customer_address' => null]);
        $url = route('inquiries.convert.store', $inquiry);

        $this->actingAs($staff)->get(route('repairs.create', ['inquiry_id' => $inquiry->id]))
            ->assertOk()->assertViewHas('prefillCustomer', null);
        $this->post($url, $this->registration($inquiry))->assertSessionHasErrors(['email', 'mobile']);
        $this->assertNull($inquiry->fresh()->converted_repair_id);
        $this->assertDatabaseCount('repair_orders', 0);

        $payload = $this->registration($inquiry, [
            'email' => 'completed@example.test', 'mobile' => '09170001007',
            'devices' => [
                ['type' => 'Tablet', 'brand_model' => 'Apple iPad Air', 'problem_description' => 'Cracked display'],
                ['type' => 'Phone', 'brand_model' => 'Samsung A54', 'problem_description' => 'No power', 'agreed_estimate' => '450.00'],
            ],
        ]);
        $this->post($url, $payload)->assertSessionHasNoErrors();

        $inquiry->refresh();
        $order = RepairOrder::query()->sole();
        $jobs = $order->jobs;
        $this->assertSame(Inquiry::STATUS_CONVERTED_TO_REPAIR, $inquiry->status);
        $this->assertSame($jobs->first()->id, $inquiry->converted_repair_id);
        $this->assertSame([$order->reference_number, $order->reference_number], $jobs->map->trackingReference()->all());
        $this->assertSame([RepairTicket::STATUS_RECEIVED, RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL], $jobs->pluck('status')->all());
        $this->assertSame([$inquiry->customer_id, $inquiry->customer_id], $jobs->map(fn (RepairTicket $job): int => $job->device->customer_id)->all());

        $this->actingAs($retryingStaff)->post($url, $payload)->assertRedirect(route('repairs.show', $jobs->first()));
        $this->assertDatabaseCount('repair_orders', 1);
        $this->assertDatabaseCount('customers', 1);
        $this->assertDatabaseCount('devices', 2);
    }

    #[TestWith(['Administrator'])]
    #[TestWith(['Technician'])]
    public function test_opening_another_inquiry_cannot_restore_a_previous_customer_or_intake_key(string $role): void
    {
        $staff = User::factory()->create(['role' => $role]);
        $customer = Customer::factory()->create(['name' => 'Previous Form Customer', 'email' => 'previous@example.test']);
        $first = $this->inquiry(['customer_email' => $customer->email]);
        $second = $this->inquiry(['customer_name' => 'Second Inquiry Customer', 'customer_address' => 'Second inquiry address']);
        $stale = [
            'inquiry_id' => $first->id, 'customer_mode' => 'existing', 'customer_id' => $customer->id,
            'email' => $customer->email, 'intake_key' => (string) Str::uuid(), 'address' => 'Stale address',
        ];

        $this->actingAs($staff)->withSession(['_old_input' => $stale])
            ->get(route('repairs.create', ['inquiry_id' => $first->id]))
            ->assertViewHas('prefillCustomer', fn (Customer $prefill): bool => $prefill->is($customer));
        $this->withSession(['_old_input' => $stale])
            ->get(route('repairs.create', ['inquiry_id' => $second->id, 'customer_id' => $customer->id]))
            ->assertOk()
            ->assertViewHas('oldIntakeInput', [])
            ->assertViewHas('initialAddress', ['formatted_address' => 'Second inquiry address'])
            ->assertSee('name="inquiry_id" value="'.$second->id.'"', false)
            ->assertDontSee($customer->email)
            ->assertDontSee($stale['intake_key']);
    }

    #[TestWith(['Shop Manager'])]
    #[TestWith(['Cashier'])]
    #[TestWith(['Inventory Staff'])]
    public function test_roles_without_repair_creation_permission_cannot_preview_submit_or_search(string $role): void
    {
        $staff = User::factory()->create(['role' => $role]);
        $inquiry = $this->inquiry();

        $this->actingAs($staff)->get(route('inquiries.convert', $inquiry))->assertForbidden();
        $this->post(route('inquiries.convert.store', $inquiry), $this->registration($inquiry))->assertForbidden();
        $this->getJson(route('repairs.intake-customers', ['q' => $inquiry->customer_email]))->assertForbidden();
    }

    public function test_technician_without_customer_access_cannot_load_or_submit_a_saved_customer(): void
    {
        $staff = User::factory()->create(['role' => 'Technician']);
        RolePermission::query()->create(['role' => 'Technician', 'module' => 'Customers', 'is_allowed' => false]);
        $customer = Customer::factory()->create(['email' => 'inquiry@example.test', 'address' => 'Private saved address']);
        $inquiry = $this->inquiry(['customer_id' => $customer->id]);

        $this->actingAs($staff)->get(route('repairs.create', ['inquiry_id' => $inquiry->id]))
            ->assertOk()->assertDontSee('Private saved address')->assertViewHas('prefillCustomer', null);
        $this->getJson(route('repairs.intake-customers', ['q' => $customer->email]))->assertForbidden();
        $this->post(route('inquiries.convert.store', $inquiry), $this->registration($inquiry, [
            'customer_mode' => 'existing', 'customer_id' => $customer->id, 'confirmed_customer' => (string) $customer->id,
        ]))->assertForbidden();
    }

    /** @param array<string, mixed> $overrides */
    private function registration(Inquiry $inquiry, array $overrides = []): array
    {
        return $overrides + [
            'customer_mode' => 'new',
            'name' => $inquiry->customer_name,
            'email' => $inquiry->customer_email,
            'mobile' => $inquiry->customer_phone,
            'address' => $inquiry->customer_address ?? 'Visit address',
            'devices' => [['type' => 'Tablet', 'brand_model' => 'Apple iPad Air', 'problem_description' => $inquiry->problem_description]],
        ];
    }

    /** @param array<string, mixed> $attributes */
    private function inquiry(array $attributes = []): Inquiry
    {
        return Inquiry::query()->create($attributes + [
            'reference_number' => 'INQ-'.Str::upper(Str::random(12)),
            'customer_name' => 'Inquiry Customer',
            'customer_email' => 'inquiry@example.test',
            'customer_phone' => '09170001003',
            'device_type' => 'Tablet',
            'device_brand' => 'Apple',
            'device_model' => 'iPad Air',
            'issue_category' => 'Screen',
            'problem_description' => 'Display is cracked.',
            'status' => Inquiry::STATUS_NEW,
            'access_token_hash' => hash('sha256', Str::random(32)),
        ]);
    }
}

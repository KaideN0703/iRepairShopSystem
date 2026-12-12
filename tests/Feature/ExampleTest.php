<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerReview;
use App\Models\Device;
use App\Models\RepairTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_loads_and_unauthenticated_dashboard_redirects_to_staff_login(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('iRepairLink')
            ->assertSee(route('portal.track'))
            ->assertSee(route('portal.inquiries.store'))
            ->assertDontSee(route('login'));

        $this->get('/login')->assertNotFound();

        $this->get(route('dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_landing_page_inquiry_endpoint_creates_inquiry_and_returns_conversation_url(): void
    {
        $response = $this->postJson(route('portal.inquiries.store'), [
            'name' => 'Juan Dela Cruz',
            'phone' => '0917-123-4567',
            'email' => 'juan@example.com',
            'device_brand' => 'Apple',
            'device_model' => 'iPhone 13',
            'issue_category' => 'LCD / Screen Problem',
            'problem_description' => 'Cracked OLED display after accidental drop.',
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['reference_number', 'conversation_url', 'status', 'message'])
            ->assertJsonPath('status', 'NEW');
    }

    public function test_public_login_and_customer_portal_pages_load(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Sign in');

        $this->get(route('portal.track'))
            ->assertOk()
            ->assertSee('Track your repair')
            ->assertDontSee('Staff sign in');
    }

    public function test_customer_can_rate_with_stars_when_device_is_released_and_published(): void
    {
        $admin = User::factory()->create(['role' => 'Administrator']);

        $customer = Customer::query()->create([
            'name' => 'Ana Santos',
            'mobile' => '09171234567',
            'mobile_last4' => '4567',
            'email' => 'ana@example.com',
        ]);

        $device = Device::query()->create([
            'customer_id' => $customer->id,
            'type' => 'Phone',
            'brand_model' => 'iPhone 14',
        ]);

        $ticket = RepairTicket::query()->create([
            'ticket_number' => 'RS-9001',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'problem_description' => 'Battery drains fast',
            'recommended_repair' => 'Battery Replacement',
            'status' => RepairTicket::STATUS_IN_PROGRESS,
            'quotation_status' => 'Approved',
        ]);

        $this->verifyRepairTracking($ticket);

        // Unreleased devices cannot submit verified reviews
        $this->post(route('portal.reviews.store'), [
            'ref' => 'RS-9001',
            'rating' => 5,
            'feedback' => 'Premature review attempt',
            'publication_consent' => '1',
        ])->assertSessionHasErrors('rating');

        $this->assertDatabaseCount('customer_reviews', 0);

        // Once released to the customer, verified review can be submitted
        $ticket->update(['status' => RepairTicket::STATUS_RELEASED]);

        $this->post(route('portal.reviews.store'), [
            'ref' => 'RS-9001',
            'rating' => 5,
            'feedback' => 'Works like new!',
            'publication_consent' => '1',
        ])->assertRedirect(route('portal.track', ['ref' => 'RS-9001']));

        $review = CustomerReview::query()->where('repair_ticket_id', $ticket->id)->firstOrFail();
        $this->assertSame(CustomerReview::STATUS_PUBLISHED, $review->status);

        $this->get(route('portal.track', ['ref' => 'RS-9001']))
            ->assertOk()
            ->assertSee('Works like new!')
            ->assertSee('Displayed publicly on iRepairLink.');

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('What our customers say')
            ->assertSee('5.0')
            ->assertSee('Works like new!')
            ->assertSee('Ana S.')
            ->assertSee('Battery Replacement')
            ->assertSee('Verified customer')
            ->assertDontSee('RS-9001')
            ->assertDontSee('09171234567')
            ->assertDontSee('ana@example.com');
    }
}

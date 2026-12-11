<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerReview;
use App\Models\Device;
use App\Models\RepairTicket;
use App\Models\RolePermission;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingPageCmsPhaseOneTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_shows_friendly_empty_state_when_no_active_services_exist(): void
    {
        Service::query()->update(['is_active' => false]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Our repair services list is currently being updated.')
            ->assertDontSee('id="tab-all"', false)
            ->assertDontSee('Popular (0)');
    }

    public function test_landing_page_hides_popular_label_and_shows_all_services_when_zero_services_are_popular(): void
    {
        Service::query()->delete();

        Service::query()->create([
            'name' => 'Charging Port Swap',
            'category' => Service::CATEGORY_REPLACE,
            'description' => 'Replace worn USB-C connector',
            'is_popular' => false,
            'is_active' => true,
            'sort_order' => 1,
        ]);
        Service::query()->create([
            'name' => 'Speaker Cleaning',
            'category' => Service::CATEGORY_REPAIR,
            'description' => 'Restore muffled audio output',
            'is_popular' => false,
            'is_active' => true,
            'sort_order' => 2,
        ]);

        $response = $this->get(route('home'))->assertOk();

        $response
            ->assertSee('All (2)')
            ->assertDontSee('Popular (0)')
            ->assertSee('Charging Port Swap')
            ->assertSee('Speaker Cleaning')
            ->assertDontSee('data-extra="true"', false);
    }

    public function test_landing_page_hides_category_group_with_no_popular_items_in_initial_popular_view(): void
    {
        Service::query()->delete();

        Service::query()->create([
            'name' => 'Mi Account',
            'category' => Service::CATEGORY_REMOVE,
            'is_popular' => false,
            'is_active' => true,
            'sort_order' => 1,
        ]);
        Service::query()->create([
            'name' => 'Broken LCD',
            'category' => Service::CATEGORY_REPLACE,
            'is_popular' => true,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $content = $this->get(route('home'))->assertOk()->getContent();

        $this->assertStringContainsString('Popular (1)', $content);
        $this->assertMatchesRegularExpression('/<section class="service-group" data-category="remove"[^>]*hidden/', $content);
        $this->assertDoesNotMatchRegularExpression('/<section class="service-group" data-category="replace"[^>]*hidden/', $content);
    }

    public function test_review_moderation_logs_to_user_audit_trail_and_respects_role_permissions(): void
    {
        $admin = User::factory()->create(['role' => 'Administrator', 'is_active' => true]);
        $tech = User::factory()->create(['role' => 'Technician', 'is_active' => true]);
        $manager = User::factory()->create(['role' => 'Shop Manager', 'is_active' => true]);

        $customer = Customer::query()->create([
            'name' => 'Liza Cruz',
            'mobile' => '09171234567',
            'email' => 'liza@example.com',
        ]);
        $device = Device::query()->create([
            'customer_id' => $customer->id,
            'type' => 'Phone',
            'brand_model' => 'Samsung Galaxy A54',
        ]);
        $ticket = RepairTicket::query()->create([
            'ticket_number' => 'JOB-2026-5001',
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'problem_description' => 'Dead battery',
            'status' => RepairTicket::STATUS_RELEASED,
            'released_at' => now(),
        ]);
        $review = CustomerReview::query()->create([
            'customer_id' => $customer->id,
            'repair_ticket_id' => $ticket->id,
            'rating' => 5,
            'feedback' => 'Fast and reliable service.',
            'publication_consent' => true,
            'status' => CustomerReview::STATUS_PUBLISHED,
        ]);

        // Technician is denied by default RolePermission matrix
        $this->actingAs($tech)->patch(route('reviews.moderate', $review), [
            'action' => 'hide',
            'moderation_reason' => 'Spam',
        ])->assertForbidden();

        // Revoking Customer reviews module access from Shop Manager blocks moderation
        RolePermission::query()->updateOrCreate(
            ['module' => 'Customer reviews', 'role' => 'Shop Manager'],
            ['is_allowed' => false]
        );
        RolePermission::clearCache();

        $this->actingAs($manager)->patch(route('reviews.moderate', $review), [
            'action' => 'hide',
            'moderation_reason' => 'Spam',
        ])->assertForbidden();

        // Administrator hides review -> logged under 'user' category and excluded from landing page
        $this->actingAs($admin)->patch(route('reviews.moderate', $review), [
            'action' => 'hide',
            'moderation_reason' => 'Spam',
        ])->assertRedirect();

        $this->assertDatabaseHas('audit_logs', [
            'category' => 'user',
            'action_text' => "Hid customer review #{$review->id} (Reason: Spam).",
        ]);

        $this->actingAs($admin)
            ->get(route('audit.index', ['tab' => 'User activity']))
            ->assertOk()
            ->assertSee("Hid customer review #{$review->id} (Reason: Spam).");

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('No customer reviews yet.')
            ->assertDontSee('Fast and reliable service.');

        // Administrator restores review -> logged under 'user' category and visible again
        $this->actingAs($admin)->patch(route('reviews.moderate', $review), [
            'action' => 'restore',
        ])->assertRedirect();

        $this->assertTrue(
            AuditLog::query()
                ->where('category', 'user')
                ->where('action_text', "Restored customer review #{$review->id} to published status.")
                ->exists()
        );

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Fast and reliable service.')
            ->assertSee('Based on 1 customer review');
    }
}

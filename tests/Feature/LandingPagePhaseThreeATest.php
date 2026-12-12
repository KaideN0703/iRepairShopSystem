<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerReview;
use App\Models\Device;
use App\Models\RepairTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class LandingPagePhaseThreeATest extends TestCase
{
    use RefreshDatabase;

    private function createReleasedTicket(string $ticketNumber, string $customerName): RepairTicket
    {
        $customer = Customer::query()->create([
            'name' => $customerName,
            'mobile' => '0917'.random_int(1000000, 9999999),
            'email' => strtolower(str_replace(' ', '.', $customerName)).'@example.com',
        ]);

        $device = Device::query()->create([
            'customer_id' => $customer->id,
            'type' => 'Phone',
            'brand_model' => 'iPhone 13',
        ]);

        return RepairTicket::query()->create([
            'ticket_number' => $ticketNumber,
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'problem_description' => 'Broken LCD',
            'recommended_repair' => 'LCD Replacement',
            'status' => RepairTicket::STATUS_RELEASED,
            'released_at' => now(),
        ]);
    }

    public function test_landing_page_counts_every_published_rating_but_shows_cards_only_for_written_reviews(): void
    {
        $admin = User::factory()->create(['role' => 'Administrator', 'is_active' => true]);

        $t1 = $this->createReleasedTicket('JOB-3A-001', 'Ana Reyes');
        $t2 = $this->createReleasedTicket('JOB-3A-002', 'Ben Cruz');
        $t3 = $this->createReleasedTicket('JOB-3A-003', 'Cara Lim');
        $t4 = $this->createReleasedTicket('JOB-3A-004', 'Dan Uy');

        // Review with real written feedback (4 stars)
        CustomerReview::query()->create([
            'customer_id' => $t1->customer_id,
            'repair_ticket_id' => $t1->id,
            'rating' => 4,
            'feedback' => 'Screen replacement was clean and fast.',
            'publication_consent' => true,
            'status' => CustomerReview::STATUS_PUBLISHED,
        ]);

        // Star-only published reviews (5 stars each): counted in the rating, no review card
        CustomerReview::query()->create([
            'customer_id' => $t2->customer_id,
            'repair_ticket_id' => $t2->id,
            'rating' => 5,
            'feedback' => null,
            'publication_consent' => true,
            'status' => CustomerReview::STATUS_PUBLISHED,
        ]);
        CustomerReview::query()->create([
            'customer_id' => $t3->customer_id,
            'repair_ticket_id' => $t3->id,
            'rating' => 5,
            'feedback' => "   \n\t  ",
            'publication_consent' => true,
            'status' => CustomerReview::STATUS_PUBLISHED,
        ]);

        // Hidden review with feedback (1 star — must stay excluded)
        CustomerReview::query()->create([
            'customer_id' => $t4->customer_id,
            'repair_ticket_id' => $t4->id,
            'rating' => 1,
            'feedback' => 'Hidden spam entry.',
            'publication_consent' => true,
            'status' => CustomerReview::STATUS_HIDDEN,
            'moderation_reason' => 'Spam',
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('<strong>4.7 / 5</strong> from 3 customer reviews', false)
            ->assertSee('Based on 3 customer reviews')
            ->assertSee('Screen replacement was clean and fast.')
            ->assertSee('Ana R.')
            ->assertDontSee('Ben C.')
            ->assertDontSee('Cara L.')
            ->assertDontSee('Hidden spam entry.');

        // All 4 reviews remain in the database and visible to admin moderation
        $this->assertDatabaseCount('customer_reviews', 4);
        $this->actingAs($admin)
            ->get(route('reviews.index'))
            ->assertOk()
            ->assertSee('Ana Reyes')
            ->assertSee('Ben Cruz')
            ->assertSee('Cara Lim')
            ->assertSee('Dan Uy');
    }

    public function test_landing_page_shows_the_rating_of_star_only_reviews_and_hides_it_when_there_are_none(): void
    {
        $ticket = $this->createReleasedTicket('JOB-3A-010', 'Elena Sy');

        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('id="reviews"', false)
            ->assertDontSee('class="hero-rating-link"', false);

        CustomerReview::query()->create([
            'customer_id' => $ticket->customer_id,
            'repair_ticket_id' => $ticket->id,
            'rating' => 5,
            'feedback' => '   ',
            'publication_consent' => true,
            'status' => CustomerReview::STATUS_PUBLISHED,
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('id="reviews"', false)
            ->assertSee('<strong>5.0 / 5</strong> from 1 customer review', false)
            ->assertSee('Based on 1 customer review')
            ->assertDontSee('class="satisfaction-card"', false);
    }

    public function test_landing_page_has_no_email_like_strings_that_cloudflare_obfuscates_and_renders_clean_map_and_tel_links(): void
    {
        $response = $this->get(route('home'))->assertOk();
        $html = $response->getContent();

        // 3A-2: Email input placeholder & error message avoid email-like strings
        $response
            ->assertSee('placeholder="Enter your email address"', false)
            ->assertDontSee('maria@email.com')
            ->assertDontSee('name@example.com');

        // 3A-3: Map iframe has loading="lazy", title, and noscript fallback
        $response
            ->assertSee('id="shop-map-iframe"', false)
            ->assertSee('loading="lazy"', false)
            ->assertSee('Open in Google Maps')
            ->assertSee('Directions');

        // 3A-4: Clickable tel: links with +63 normalization preserving displayed format
        $response
            ->assertSee('href="tel:+639760666634"', false)
            ->assertSee('0976 066 6634')
            ->assertSee('href="tel:+639278382900"', false)
            ->assertSee('0927 838 2900');

        // Verify no raw email pattern appears in visible HTML body
        $body = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $html) ?? $html;
        $this->assertDoesNotMatchRegularExpression('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $body);
    }

    public function test_phone_link_blade_component_normalizes_numbers_and_hides_when_empty(): void
    {
        $rendered = trim(Blade::render('<x-phone-link number="0976 066 6634" class="test-cls" />'));
        $this->assertSame('<a href="tel:+639760666634" class="test-cls">0976 066 6634</a>', $rendered);

        $empty = trim(Blade::render('<x-phone-link number="" />'));
        $this->assertSame('', $empty);
    }
}

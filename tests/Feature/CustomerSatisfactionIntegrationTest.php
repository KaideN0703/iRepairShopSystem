<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerReview;
use App\Models\Device;
use App\Models\RepairTicket;
use App\Models\ReviewImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomerSatisfactionIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
    }

    /**
     * @return array{customer: Customer, device: Device, ticket: RepairTicket}
     */
    private function createTicketWithStatus(string $status, string $ticketNumber = 'RS-8001', ?Customer $existingCustomer = null): array
    {
        $customer = $existingCustomer ?? Customer::query()->create([
            'name' => 'John Mendoza',
            'mobile' => '0917-555-1234',
            'email' => 'john.mendoza@example.com',
            'address' => 'Poblacion IX, Cotabato City',
        ]);

        $device = Device::query()->create([
            'customer_id' => $customer->id,
            'type' => 'Phone',
            'brand_model' => 'iPhone 13 Pro',
            'serial_imei' => 'IMEI-359988776655443',
        ]);

        $ticket = RepairTicket::query()->create([
            'ticket_number' => $ticketNumber,
            'customer_id' => $customer->id,
            'device_id' => $device->id,
            'problem_description' => 'Shattered front screen',
            'recommended_repair' => 'LCD Replacement',
            'status' => $status,
            'quotation_status' => 'Approved',
        ]);

        return [
            'customer' => $customer,
            'device' => $device,
            'ticket' => $ticket,
        ];
    }

    public function test_reviews_section_and_links_are_hidden_when_no_published_reviews_exist(): void
    {
        // Remove seeded demo customer_messages-based migration artifacts if any exist
        CustomerReview::query()->delete();

        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('id="showcase"', false)
            ->assertDontSee('What our customers say')
            ->assertDontSee('href="#reviews"', false)
            ->assertDontSee('View All Reviews');
    }

    public function test_photo_filter_empty_state_distinguishes_reviews_without_photos(): void
    {
        CustomerReview::query()->delete();
        $ticket = $this->createTicketWithStatus(RepairTicket::STATUS_RELEASED, 'RS-8001')['ticket'];
        CustomerReview::query()->create([
            'customer_id' => $ticket->customer_id,
            'repair_ticket_id' => $ticket->id,
            'rating' => 5,
            'publication_consent' => true,
            'status' => CustomerReview::STATUS_PUBLISHED,
        ]);

        $this->get(route('reviews.public', ['filter' => 'with_photos']))
            ->assertOk()
            ->assertSee('Based on 1 customer review')
            ->assertSee('No reviews with photos.');
    }

    public function test_incomplete_and_ready_for_pickup_but_unreleased_transactions_cannot_submit_verified_reviews(): void
    {
        $inProgress = $this->createTicketWithStatus(RepairTicket::STATUS_IN_PROGRESS, 'RS-8010')['ticket'];
        $this->verifyRepairTracking($inProgress);
        $readyForPickup = $this->createTicketWithStatus(RepairTicket::STATUS_READY_FOR_PICKUP, 'RS-8011')['ticket'];
        $this->verifyRepairTracking($readyForPickup);

        // Review form must not appear on portal for unreleased devices
        $this->get(route('portal.track', ['ref' => $inProgress->ticket_number]))
            ->assertOk()
            ->assertDontSee('Rate Your Repair Experience');

        $this->get(route('portal.track', ['ref' => $readyForPickup->ticket_number]))
            ->assertOk()
            ->assertDontSee('Rate Your Repair Experience')
            ->assertDontSee('Customer review unlocks after pickup');

        // Backend strictly rejects both incomplete and repaired-but-unreleased transactions
        $this->post(route('portal.reviews.store'), [
            'ref' => $inProgress->ticket_number,
            'rating' => 5,
            'feedback' => 'In progress attempt',
            'publication_consent' => '1',
        ])->assertSessionHasErrors('rating');

        $this->post(route('portal.reviews.store'), [
            'ref' => $readyForPickup->ticket_number,
            'rating' => 5,
            'feedback' => 'Ready but unreleased attempt',
            'publication_consent' => '1',
        ])->assertSessionHasErrors('rating');

        $this->assertDatabaseCount('customer_reviews', 0);
    }

    public function test_eligible_customer_can_submit_without_photos_and_with_multiple_photos_and_prevents_duplicates(): void
    {
        $data = $this->createTicketWithStatus(RepairTicket::STATUS_RELEASED, 'RS-8020');
        $customer = $data['customer'];
        $ticket1 = $data['ticket'];
        $this->verifyRepairTracking($ticket1);

        // Portal displays the review form cleanly once Released
        $this->get(route('portal.track', ['ref' => $ticket1->ticket_number]))
            ->assertOk()
            ->assertSee('Rate Your Repair Experience')
            ->assertSee('Submit Review');

        // Submit without written feedback or photos (stars only + internal only)
        $this->post(route('portal.reviews.store'), [
            'ref' => $ticket1->ticket_number,
            'rating' => 5,
        ])->assertRedirect(route('portal.track', ['ref' => $ticket1->ticket_number]))
            ->assertSessionHas('review_submitted_message', 'Thank you for sharing your experience! Your feedback helps us improve our services.');

        $review1 = CustomerReview::query()->where('repair_ticket_id', $ticket1->id)->firstOrFail();
        $this->assertSame(5, $review1->rating);
        $this->assertNull($review1->feedback);
        $this->assertFalse($review1->publication_consent);
        $this->assertSame(CustomerReview::STATUS_PUBLISHED, $review1->status);

        // Duplicate review for same transaction is blocked
        $this->post(route('portal.reviews.store'), [
            'ref' => $ticket1->ticket_number,
            'rating' => 4,
            'feedback' => 'Duplicate attempt',
            'publication_consent' => '1',
        ])->assertSessionHasErrors('rating');

        $this->assertSame(1, CustomerReview::query()->where('repair_ticket_id', $ticket1->id)->count());

        // Same customer with a SECOND completed transaction can review separately with 3 photos
        $ticket2 = $this->createTicketWithStatus(RepairTicket::STATUS_RELEASED, 'RS-8021', $customer)['ticket'];
        $this->verifyRepairTracking($ticket2);

        $this->post(route('portal.reviews.store'), [
            'ref' => $ticket2->ticket_number,
            'rating' => 5,
            'feedback' => 'My phone works perfectly again. Thank you for the excellent service!',
            'publication_consent' => '1',
            'photos' => [
                UploadedFile::fake()->image('repaired-1.jpg', 800, 600),
                UploadedFile::fake()->image('repaired-2.png', 1800, 1200),
                UploadedFile::fake()->image('repaired-3.webp', 640, 480),
            ],
        ])->assertRedirect(route('portal.track', ['ref' => $ticket2->ticket_number]));

        $review2 = CustomerReview::query()->with('images')->where('repair_ticket_id', $ticket2->id)->firstOrFail();
        $this->assertSame(3, $review2->images->count());

        foreach ($review2->images as $img) {
            Storage::disk('local')->assertExists($img->image_path);
        }
    }

    public function test_validation_rejects_invalid_ratings_file_types_oversized_files_and_excess_photos(): void
    {
        $ticket = $this->createTicketWithStatus(RepairTicket::STATUS_RELEASED, 'RS-8030')['ticket'];

        // Invalid ratings
        $this->post(route('portal.reviews.store'), [
            'ref' => $ticket->ticket_number,
            'rating' => 0,
        ])->assertSessionHasErrors('rating');

        $this->post(route('portal.reviews.store'), [
            'ref' => $ticket->ticket_number,
            'rating' => 6,
        ])->assertSessionHasErrors('rating');

        // Feedback > 1,000 chars rejected
        $this->post(route('portal.reviews.store'), [
            'ref' => $ticket->ticket_number,
            'rating' => 5,
            'feedback' => str_repeat('a', 1001),
        ])->assertSessionHasErrors('feedback');

        // Invalid file type
        $this->post(route('portal.reviews.store'), [
            'ref' => $ticket->ticket_number,
            'rating' => 5,
            'photos' => [UploadedFile::fake()->create('script.txt', 10, 'text/plain')],
        ])->assertSessionHasErrors('photos.0');

        // Oversized photo (> 5 MB / 5120 KB)
        $this->post(route('portal.reviews.store'), [
            'ref' => $ticket->ticket_number,
            'rating' => 5,
            'photos' => [UploadedFile::fake()->create('huge.jpg', 5500, 'image/jpeg')],
        ])->assertSessionHasErrors('photos.0');

        // More than 3 photos rejected
        $this->post(route('portal.reviews.store'), [
            'ref' => $ticket->ticket_number,
            'rating' => 5,
            'photos' => [
                UploadedFile::fake()->image('p1.jpg'),
                UploadedFile::fake()->image('p2.jpg'),
                UploadedFile::fake()->image('p3.jpg'),
                UploadedFile::fake()->image('p4.jpg'),
            ],
        ])->assertSessionHasErrors('photos');

        $this->assertDatabaseCount('customer_reviews', 0);
    }

    public function test_customers_cannot_review_or_modify_another_customers_transaction_and_owner_can_edit(): void
    {
        $ticketA = $this->createTicketWithStatus(RepairTicket::STATUS_RELEASED, 'RS-8040')['ticket'];
        $this->verifyRepairTracking($ticketA);
        $otherCustomer = Customer::query()->create([
            'name' => 'Angela Reyes',
            'mobile' => '0917-666-7777',
            'email' => 'angela@example.com',
        ]);
        $ticketB = $this->createTicketWithStatus(RepairTicket::STATUS_RELEASED, 'RS-8041', $otherCustomer)['ticket'];
        $this->verifyRepairTracking($ticketB);

        // Customer cannot tamper with customer_id or repair_ticket_id to spoof another customer's transaction
        $this->post(route('portal.reviews.store'), [
            'ref' => $ticketA->ticket_number,
            'customer_id' => $otherCustomer->id,
            'rating' => 5,
        ])->assertForbidden();

        // Legitimate submission on Ticket A
        $this->post(route('portal.reviews.store'), [
            'ref' => $ticketA->ticket_number,
            'rating' => 5,
            'feedback' => 'Clean work!',
            'publication_consent' => '1',
        ])->assertRedirect();

        $reviewA = CustomerReview::query()->where('repair_ticket_id', $ticketA->id)->firstOrFail();

        // Customer on Ticket B cannot edit Ticket A's review
        $this->patch(route('portal.reviews.update', $reviewA), [
            'ref' => $ticketB->ticket_number,
            'rating' => 1,
            'feedback' => 'Hijacked',
        ])->assertForbidden();

        // Owner editing their own review works and stays published if consented
        $this->patch(route('portal.reviews.update', $reviewA), [
            'ref' => $ticketA->ticket_number,
            'rating' => 4,
            'feedback' => 'Updated review text after a week of testing.',
            'publication_consent' => '1',
        ])->assertRedirect();

        $reviewA->refresh();
        $this->assertSame(4, $reviewA->rating);
        $this->assertSame('Updated review text after a week of testing.', $reviewA->feedback);
        $this->assertSame(CustomerReview::STATUS_PUBLISHED, $reviewA->status);
    }

    public function test_staff_reviews_access_consent_privacy_and_dynamic_satisfaction_calculations(): void
    {
        CustomerReview::query()->delete();

        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();

        $t1 = $this->createTicketWithStatus(RepairTicket::STATUS_RELEASED, 'RS-8050')['ticket'];
        $this->verifyRepairTracking($t1);
        $t2 = $this->createTicketWithStatus(RepairTicket::STATUS_RELEASED, 'RS-8051', Customer::query()->create([
            'name' => 'Angela Reyes',
            'mobile' => '0917-888-9999',
            'email' => 'angela.r@example.com',
        ]))['ticket'];
        $this->verifyRepairTracking($t2);
        $t3 = $this->createTicketWithStatus(RepairTicket::STATUS_RELEASED, 'RS-8052', Customer::query()->create([
            'name' => 'Marco Dizon',
            'mobile' => '0917-333-4444',
            'email' => 'marco.d@example.com',
        ]))['ticket'];
        $this->verifyRepairTracking($t3);

        // Review 1: 5 stars, consented, with photo
        $this->post(route('portal.reviews.store'), [
            'ref' => $t1->ticket_number,
            'rating' => 5,
            'feedback' => 'Screen looks spotless.',
            'publication_consent' => '1',
            'photos' => [UploadedFile::fake()->image('lcd-proof.jpg', 600, 400)],
        ])->assertRedirect();

        // Review 2: 2 stars (legitimate negative review), consented
        $this->post(route('portal.reviews.store'), [
            'ref' => $t2->ticket_number,
            'rating' => 2,
            'feedback' => 'Took longer than initially promised.',
            'publication_consent' => '1',
        ])->assertRedirect();

        // Review 3: 5 stars, WITHOUT public consent (internal-only) with photo
        $this->post(route('portal.reviews.store'), [
            'ref' => $t3->ticket_number,
            'rating' => 5,
            'feedback' => 'Private internal feedback only.',
            'photos' => [UploadedFile::fake()->image('private-proof.jpg', 600, 400)],
        ])->assertRedirect();

        $r1 = CustomerReview::query()->where('repair_ticket_id', $t1->id)->firstOrFail();
        $r3 = CustomerReview::query()->where('repair_ticket_id', $t3->id)->firstOrFail();
        $r1Image = ReviewImage::query()->where('customer_review_id', $r1->id)->firstOrFail();
        $r3Image = ReviewImage::query()->where('customer_review_id', $r3->id)->firstOrFail();

        // Public consented image is accessible; unconsented internal image returns 403 to unauthenticated public visitors
        $this->get(route('reviews.images.view', $r1Image))->assertOk();
        $this->get(route('reviews.images.view', $r3Image))->assertForbidden();

        // Unauthorized roles cannot view staff review index; authorized manager sees clean view without Hide controls
        $this->actingAs($tech)->get(route('reviews.index'))->assertForbidden();
        $this->actingAs($manager)
            ->get(route('reviews.index'))
            ->assertOk()
            ->assertSee('Screen looks spotless.')
            ->assertSee('Private internal feedback only.')
            ->assertDontSee('Confirm Hide');

        // Average = (5 + 2) / 2 = 3.5 across 2 consented reviews; R3 (no consent) excluded!
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('3.5')
            ->assertSee('Based on 2 customer reviews')
            ->assertSee('Screen looks spotless.')
            ->assertSee('Took longer than initially promised.')
            ->assertSee('John M.')
            ->assertSee('Angela R.')
            ->assertDontSee('Private internal feedback only.')
            ->assertDontSee('IMEI-359988776655443')
            ->assertDontSee('RS-8050')
            ->assertDontSee('john.mendoza@example.com')
            ->assertDontSee('0917-555-1234');

        // Audit log recorded review submission
        $this->assertTrue(
            AuditLog::query()
                ->where('ticket_number', 'RS-8050')
                ->where('action_text', 'like', '%verified review%')
                ->exists()
        );
    }

    public function test_homepage_caps_at_six_reviews_and_view_all_reviews_page_filters_properly(): void
    {
        CustomerReview::query()->delete();
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();

        for ($i = 1; $i <= 7; $i++) {
            $cust = Customer::query()->create([
                'name' => "Customer{$i} Santos",
                'mobile' => "0917000000{$i}",
            ]);
            $tk = $this->createTicketWithStatus(RepairTicket::STATUS_RELEASED, "RS-810{$i}", $cust)['ticket'];
            $review = CustomerReview::query()->create([
                'customer_id' => $cust->id,
                'repair_ticket_id' => $tk->id,
                'rating' => $i === 1 ? 2 : 5,
                'feedback' => "Review body entry #{$i}",
                'publication_consent' => true,
                'status' => CustomerReview::STATUS_PUBLISHED,
                'moderated_by' => $admin->id,
                'moderated_at' => now(),
            ]);

            if ($i === 7) {
                ReviewImage::query()->create([
                    'customer_review_id' => $review->id,
                    'image_path' => 'review-images/sample-photo.jpg',
                    'sort_order' => 0,
                ]);
            }
        }

        // Homepage renders View All Reviews button and latest 6 reviews (omits oldest #1)
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('View all reviews')
            ->assertSee('Based on 7 customer reviews')
            ->assertSee('Review body entry #7')
            ->assertDontSee('Review body entry #1');

        // Public expanded collection filters
        $this->get(route('reviews.public', ['filter' => 'lowest']))
            ->assertOk()
            ->assertSee('Review body entry #1');

        $this->get(route('reviews.public', ['filter' => 'with_photos']))
            ->assertOk()
            ->assertSee('Review body entry #7')
            ->assertDontSee('Review body entry #2');
    }
}

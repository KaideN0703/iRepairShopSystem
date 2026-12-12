<?php

namespace Tests\Feature;

use App\Models\CustomerReview;
use App\Models\Inquiry;
use App\Models\RepairTicket;
use App\Models\Service;
use App\Models\ShopSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class LandingPagePolishTest extends TestCase
{
    use RefreshDatabase;

    public function test_structured_data_lists_phones_and_open_days_only(): void
    {
        ShopSetting::setValue('business_hours_schedule', json_encode([
            'mon' => ['closed' => false, 'open' => '09:00', 'close' => '18:00'],
            'sat' => ['closed' => false, 'open' => '09:00', 'close' => '15:00'],
            'sun' => ['closed' => true, 'open' => '', 'close' => ''],
        ]));
        ShopSetting::setValue('shop_phone_1', '0917 111 2222');
        ShopSetting::setValue('shop_phone_2', '');

        $response = $this->get(route('home'));

        $response->assertOk()
            ->assertSee('<link rel="canonical" href="'.route('home').'">', false)
            ->assertSee('<meta property="og:image" content="'.asset('images/workshop-bench.jpg').'">', false);

        $business = $this->structuredData($response);
        $this->assertSame('LocalBusiness', $business['@type']);
        $this->assertSame(['0917 111 2222'], $business['telephone']);
        $this->assertSame(
            [['https://schema.org/Monday', '09:00', '18:00'], ['https://schema.org/Saturday', '09:00', '15:00']],
            array_map(fn (array $day): array => [$day['dayOfWeek'], $day['opens'], $day['closes']], $business['openingHoursSpecification']),
        );
    }

    public function test_structured_data_omits_unset_hours_and_cannot_break_out_of_its_script_tag(): void
    {
        ShopSetting::setValue('business_hours_schedule', '');
        ShopSetting::setValue('shop_name', 'Shop</script><script>alert(1)</script>');

        $response = $this->get(route('home'));

        $business = $this->structuredData($response);
        $this->assertArrayNotHasKey('openingHoursSpecification', $business);
        $this->assertSame('Shop</script><script>alert(1)</script>', $business['name']);
        $response->assertDontSee('</script><script>alert(1)', false);
    }

    public function test_google_reviews_link_renders_only_for_an_https_url(): void
    {
        $ticket = RepairTicket::factory()->create();
        CustomerReview::query()->create([
            'customer_id' => $ticket->customer_id,
            'repair_ticket_id' => $ticket->id,
            'rating' => 5,
            'feedback' => 'Fixed my screen the same day.',
            'publication_consent' => true,
            'status' => CustomerReview::STATUS_PUBLISHED,
        ]);

        $this->get(route('home'))->assertDontSee('See all on Google');

        config(['shop.google_reviews_url' => 'javascript:alert(1)']);
        $this->get(route('home'))->assertDontSee('See all on Google');

        config(['shop.google_reviews_url' => 'https://g.page/r/example/review']);
        $this->get(route('home'))
            ->assertSee('See all on Google')
            ->assertSee('href="https://g.page/r/example/review"', false);
    }

    public function test_inquiry_saves_the_chosen_repair_and_falls_back_to_it_for_an_empty_description(): void
    {
        $service = Service::query()->active()->where('category', Service::CATEGORY_REPLACE)->firstOrFail();

        $this->postJson(route('portal.inquiries.store'), $this->inquiryPayload([
            'issue_category' => 'Replace',
            'requested_service' => $service->name,
        ]))->assertCreated();

        $inquiry = Inquiry::query()->where('customer_email', 'chosen.repair@example.test')->firstOrFail();
        $this->assertSame('Replace', $inquiry->issue_category);
        $this->assertSame($service->name, $inquiry->requested_service);
        $this->assertSame($service->name, $inquiry->problem_description);
        $this->assertSame("{$service->name} (Replace)", $inquiry->issueSummary());
    }

    public function test_inquiry_keeps_the_customers_own_description(): void
    {
        $service = Service::query()->active()->firstOrFail();

        $this->postJson(route('portal.inquiries.store'), $this->inquiryPayload([
            'issue_category' => 'Repair',
            'requested_service' => $service->name,
            'other_issue' => "Screen flickers.\nThen it turns off.",
        ]))->assertCreated();

        $this->assertSame("Screen flickers.\nThen it turns off.", Inquiry::query()->where('customer_email', 'chosen.repair@example.test')->value('problem_description'));
    }

    public function test_inquiry_rejects_unknown_repairs_and_old_categories(): void
    {
        $this->postJson(route('portal.inquiries.store'), $this->inquiryPayload([
            'issue_category' => 'Replace',
            'requested_service' => 'Made-up repair',
        ]))->assertJsonValidationErrors('requested_service');

        $this->postJson(route('portal.inquiries.store'), $this->inquiryPayload([
            'issue_category' => 'LCD / Screen Problem',
        ]))->assertJsonValidationErrors('issue_category');

        $this->assertDatabaseMissing('inquiries', ['customer_email' => 'chosen.repair@example.test']);
    }

    public function test_old_inquiry_categories_still_display(): void
    {
        $inquiry = new Inquiry(['issue_category' => 'LCD / Screen Problem']);

        $this->assertSame('LCD / Screen Problem', $inquiry->issueSummary());
    }

    public function test_landing_page_drops_repeated_sections_and_uses_catalog_labels(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk()
            ->assertSee('Unlock (')
            ->assertSee('id="track-repair"', false)
            ->assertSee('href="#track-repair"', false)
            ->assertSee('Track a repair or inquiry')
            ->assertDontSee('Clear quotes, careful repairs')
            ->assertDontSee('Why choose us')
            ->assertDontSee('one clear view')
            ->assertDontSee('Track your inquiry')
            ->assertDontSee('Will I know the cost before the repair?')
            ->assertDontSee('When do I pay?');
        $this->assertSame(1, substr_count($response->getContent(), 'id="track-form"'));
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function inquiryPayload(array $overrides): array
    {
        return array_merge([
            'name' => 'Chosen Repair',
            'email' => 'chosen.repair@example.test',
            'phone' => '09171230000',
            'device_type' => 'Phone',
            'device_brand' => 'Samsung',
            'device_model' => 'A15',
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function structuredData(TestResponse $response): array
    {
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $response->getContent(), $matches);

        return json_decode($matches[1] ?? '', true, flags: JSON_THROW_ON_ERROR);
    }
}

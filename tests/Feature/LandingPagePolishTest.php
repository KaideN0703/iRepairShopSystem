<?php

namespace Tests\Feature;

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
        $this->get(route('home'))->assertDontSee('See all on Google');

        config(['shop.google_reviews_url' => 'javascript:alert(1)']);
        $this->get(route('home'))->assertDontSee('See all on Google');

        config(['shop.google_reviews_url' => 'https://g.page/r/example/review']);
        $this->get(route('home'))
            ->assertSee('See all on Google')
            ->assertSee('href="https://g.page/r/example/review"', false);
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

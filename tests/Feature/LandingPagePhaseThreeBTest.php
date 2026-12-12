<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Service;
use App\Models\ShopSetting;
use App\Models\User;
use App\Support\BusinessHours;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingPagePhaseThreeBTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_hides_all_optional_phase_3b_elements_when_empty(): void
    {
        ShopSetting::setValue('business_hours_schedule', '');
        ShopSetting::setValue('business_hours', '');
        ShopSetting::setValue('warranty_text', '');
        ShopSetting::setValue('messenger_url', '');
        ShopSetting::setValue('facebook_page_url', '');

        Service::query()->create([
            'name' => 'Board Diagnostics',
            'category' => Service::CATEGORY_REPAIR,
            'description' => 'Full motherboard fault inspection',
            'estimated_price' => null,
            'price_max' => null,
            'turnaround_text' => null,
            'is_popular' => true,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertSee('Price after diagnosis');
        $response->assertSee('Final price is confirmed after in-person diagnosis. No repair starts without your approval.');
        $response->assertDontSee('id="hero-hours-badge"', false);
        $response->assertDontSee('What are your shop hours?');
        $response->assertDontSee('Do repairs have a warranty?');
        $response->assertDontSee('Repair warranty');
        $response->assertDontSee('Message us on Messenger');
        $response->assertDontSee('₱0');
        // Sticky mobile action bar omits Message when messenger_url is empty; Send inquiry still links to #inquiry
        $response->assertSee('class="mobile-action-bar"', false);
        $response->assertSee('href="#inquiry"', false);
    }

    public function test_business_hours_grouping_and_asia_manila_open_closed_status(): void
    {
        $schedule = BusinessHours::normalize([
            'mon' => ['closed' => false, 'open' => '09:00', 'close' => '18:00'],
            'tue' => ['closed' => false, 'open' => '09:00', 'close' => '18:00'],
            'wed' => ['closed' => false, 'open' => '09:00', 'close' => '18:00'],
            'thu' => ['closed' => false, 'open' => '09:00', 'close' => '18:00'],
            'fri' => ['closed' => false, 'open' => '09:00', 'close' => '18:00'],
            'sat' => ['closed' => false, 'open' => '09:00', 'close' => '18:00'],
            'sun' => ['closed' => true, 'open' => '', 'close' => ''],
        ]);

        $this->assertSame('Mon–Sat 9:00 AM – 6:00 PM, Sun Closed', BusinessHours::formatSummary($schedule));

        // Tuesday 2:30 PM Manila -> Open now
        $openNow = BusinessHours::status($schedule, Carbon::parse('2026-12-08 14:30:00', 'Asia/Manila'));
        $this->assertNotNull($openNow);
        $this->assertTrue($openNow['is_open']);
        $this->assertSame('Open now · until 6:00 PM', $openNow['label']);

        // Tuesday 8:15 AM Manila -> Closed, opens today
        $beforeOpen = BusinessHours::status($schedule, Carbon::parse('2026-12-08 08:15:00', 'Asia/Manila'));
        $this->assertNotNull($beforeOpen);
        $this->assertFalse($beforeOpen['is_open']);
        $this->assertSame('Closed · opens today 9:00 AM', $beforeOpen['label']);

        // Saturday 7:00 PM Manila (Sunday closed) -> Closed, opens Mon 9:00 AM
        $afterSatClose = BusinessHours::status($schedule, Carbon::parse('2026-12-12 19:00:00', 'Asia/Manila'));
        $this->assertNotNull($afterSatClose);
        $this->assertFalse($afterSatClose['is_open']);
        $this->assertSame('Closed · opens Mon 9:00 AM', $afterSatClose['label']);

        // Empty schedule returns null status and empty summary
        $empty = BusinessHours::emptySchedule();
        $this->assertSame('', BusinessHours::formatSummary($empty));
        $this->assertNull(BusinessHours::status($empty));
    }

    public function test_admin_can_save_phase_3b_settings_and_render_them_on_landing_page(): void
    {
        $admin = User::factory()->create([
            'name' => 'Marco Reyes',
            'role' => 'Administrator',
            'is_active' => true,
        ]);

        $schedulePayload = [
            'mon' => ['closed' => '0', 'open' => '09:00', 'close' => '18:00'],
            'tue' => ['closed' => '0', 'open' => '09:00', 'close' => '18:00'],
            'wed' => ['closed' => '0', 'open' => '09:00', 'close' => '18:00'],
            'thu' => ['closed' => '0', 'open' => '09:00', 'close' => '18:00'],
            'fri' => ['closed' => '0', 'open' => '09:00', 'close' => '18:00'],
            'sat' => ['closed' => '0', 'open' => '09:00', 'close' => '18:00'],
            'sun' => ['closed' => '1', 'open' => '', 'close' => ''],
        ];

        $this->actingAs($admin)->post(route('settings.update'), [
            'shop_name' => 'iRepair Gadget Service Center',
            'shop_addresses' => ['2nd Floor, Padama Building, RH7 Sinsuat Avenue, Cotabato City'],
            'business_hours_schedule' => $schedulePayload,
            'warranty_text' => '30-day warranty on replaced parts.',
            'facebook_page_url' => 'https://www.facebook.com/irepaircotabato',
            'messenger_url' => 'https://m.me/irepaircotabato',
            'notification_channel' => 'Email',
            'warranty_days' => 30,
            'default_reorder_level' => 2,
            'default_part_markup_percent' => 10,
            'mail_mailer' => 'log',
            'mail_from_address' => 'noreply@irepair.com',
            'mail_from_name' => 'iRepair Gadget Service Center',
        ])->assertRedirect(route('settings.index'))->assertSessionHasNoErrors();

        $this->assertSame('Mon–Sat 9:00 AM – 6:00 PM, Sun Closed', ShopSetting::getValue('business_hours'));
        $this->assertSame('30-day warranty on replaced parts.', ShopSetting::getValue('warranty_text'));
        $this->assertSame('https://m.me/irepaircotabato', ShopSetting::getValue('messenger_url'));

        $this->assertTrue(
            AuditLog::query()
                ->where('category', 'user')
                ->where('action_text', 'like', '%updated shop settings%')
                ->exists()
        );

        Carbon::setTestNow(Carbon::parse('2026-12-08 11:00:00', 'Asia/Manila'));

        try {
            $response = $this->get(route('home'));
            $response->assertOk();
            $response->assertSee('id="hero-hours-badge"', false);
            $response->assertSee('Open now · until 6:00 PM');
            $response->assertSee('Mon–Sat 9:00 AM – 6:00 PM, Sun Closed');
            $response->assertSee('What are your shop hours?');
            $response->assertSee('Repair warranty');
            $response->assertSee('Do repairs have a warranty?');
            $response->assertSee('30-day warranty on replaced parts.');
            $response->assertSee('Message us on Messenger');
            $response->assertSee('https://m.me/irepaircotabato');
            $response->assertSee('https://www.facebook.com/irepaircotabato');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_settings_validation_rejects_invalid_messenger_url_hours_and_long_warranty(): void
    {
        $admin = User::factory()->create([
            'role' => 'Administrator',
            'is_active' => true,
        ]);

        $basePayload = [
            'shop_name' => 'iRepair Gadget Service Center',
            'notification_channel' => 'Email',
            'warranty_days' => 30,
            'default_reorder_level' => 2,
            'mail_mailer' => 'log',
            'mail_from_address' => 'noreply@irepair.com',
            'mail_from_name' => 'iRepair Gadget Service Center',
        ];

        $this->actingAs($admin)->post(route('settings.update'), array_merge($basePayload, [
            'messenger_url' => 'https://facebook.com/not-m-dot-me',
        ]))->assertSessionHasErrors('messenger_url');

        $this->actingAs($admin)->post(route('settings.update'), array_merge($basePayload, [
            'business_hours_schedule' => [
                'mon' => ['closed' => '0', 'open' => '18:00', 'close' => '09:00'],
            ],
        ]))->assertSessionHasErrors('business_hours_schedule');

        $this->actingAs($admin)->post(route('settings.update'), array_merge($basePayload, [
            'warranty_text' => str_repeat('a', 151),
        ]))->assertSessionHasErrors('warranty_text');
    }

    public function test_service_price_guidance_and_turnaround_validation_and_landing_display(): void
    {
        $admin = User::factory()->create([
            'name' => 'Marco Reyes',
            'role' => 'Administrator',
            'is_active' => true,
        ]);

        // Reject price_max < estimated_price
        $this->actingAs($admin)->post(route('services.store'), [
            'name' => 'Broken LCD',
            'category' => Service::CATEGORY_REPLACE,
            'estimated_price' => 3500,
            'price_max' => 1500,
            'turnaround_text' => 'Same day',
            'is_popular' => '1',
            'is_active' => '1',
        ])->assertSessionHasErrors('price_max');

        // Reject turnaround_text > 50 chars
        $this->actingAs($admin)->post(route('services.store'), [
            'name' => 'Broken LCD',
            'category' => Service::CATEGORY_REPLACE,
            'turnaround_text' => str_repeat('x', 51),
        ])->assertSessionHasErrors('turnaround_text');

        // Valid range service: ₱1,500 – ₱3,500 + turnaround
        $this->actingAs($admin)->post(route('services.store'), [
            'name' => 'Broken LCD',
            'category' => Service::CATEGORY_REPLACE,
            'description' => 'Shattered display replacement',
            'estimated_price' => 1500,
            'price_max' => 3500,
            'turnaround_text' => 'Same day',
            'is_popular' => '1',
            'is_active' => '1',
        ])->assertRedirect(route('services.index'))->assertSessionHasNoErrors();

        // Min only -> Starts at ₱800
        $this->actingAs($admin)->post(route('services.store'), [
            'name' => 'Battery Swap',
            'category' => Service::CATEGORY_REPLACE,
            'estimated_price' => 800,
            'price_max' => null,
            'turnaround_text' => '1–2 hours',
            'is_popular' => '1',
            'is_active' => '1',
        ])->assertRedirect(route('services.index'))->assertSessionHasNoErrors();

        // Equal min and max -> Starts at ₱500
        $this->actingAs($admin)->post(route('services.store'), [
            'name' => 'Passcode Removal',
            'category' => Service::CATEGORY_REMOVE,
            'estimated_price' => 500,
            'price_max' => 500,
            'is_popular' => '1',
            'is_active' => '1',
        ])->assertRedirect(route('services.index'))->assertSessionHasNoErrors();

        // Neither set -> Price after diagnosis
        $this->actingAs($admin)->post(route('services.store'), [
            'name' => 'Water Damage',
            'category' => Service::CATEGORY_REPAIR,
            'is_popular' => '1',
            'is_active' => '1',
        ])->assertRedirect(route('services.index'))->assertSessionHasNoErrors();

        $response = $this->get(route('home'));
        $response->assertOk();
        $response->assertSee('₱1,500 – ₱3,500');
        $response->assertSee('Same day');
        $response->assertSee('Starts at ₱800');
        $response->assertSee('1–2 hours');
        $response->assertSee('Starts at ₱500');
        $response->assertSee('Price after diagnosis');

        $this->assertTrue(
            AuditLog::query()
                ->where('category', 'user')
                ->where('action_text', 'like', "%added service 'Broken LCD'%")
                ->exists()
        );
    }
}

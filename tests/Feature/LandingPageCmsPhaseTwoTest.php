<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ShopSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class LandingPageCmsPhaseTwoTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function baseSettingsPayload(array $overrides = []): array
    {
        return array_merge([
            'shop_name' => 'iRepair Gadget Service Center',
            'branch_name' => '',
            'contact_number' => '+63 917 555 0192',
            'shop_addresses' => ['2nd Floor, Padama Building, RH7 Sinsuat Avenue, Cotabato City'],
            'notify_in_system' => '1',
            'notification_channel' => 'Email',
            'warranty_days' => '7',
            'default_reorder_level' => '2',
            'default_part_markup_percent' => '10',
            'mail_mailer' => 'log',
            'mail_from_address' => 'noreply@irepair.com',
            'mail_from_name' => 'iRepair Gadget Service Center',
        ], $overrides);
    }

    public function test_setting_helper_caches_values_and_clears_cache_on_save(): void
    {
        ShopSetting::clearCache();
        $this->assertFalse(Cache::has(ShopSetting::CACHE_KEY));

        $this->assertSame('0976 066 6634', setting('shop_phone_1'));
        $this->assertTrue(Cache::has(ShopSetting::CACHE_KEY));

        ShopSetting::setValue('shop_phone_1', '0918 222 3333');
        $this->assertFalse(Cache::has(ShopSetting::CACHE_KEY));
        $this->assertSame('0918 222 3333', setting('shop_phone_1'));
        $this->assertSame('fallback-val', setting('non_existent_key', 'fallback-val'));
    }

    public function test_admin_can_update_shop_information_and_landing_page_reflects_every_field_escaped(): void
    {
        $admin = User::factory()->create(['role' => 'Administrator', 'is_active' => true]);

        $response = $this->actingAs($admin)->post(route('settings.update'), $this->baseSettingsPayload([
            'shop_name' => 'iRepair Cotabato Hub',
            'shop_tagline' => 'Fast, transparent repairs with free diagnostics.',
            'shop_addresses' => ['3rd Floor, New Plaza, Sinsuat Ave, Cotabato City'],
            'shop_landmark' => 'Beside City Mall Main Entrance',
            'shop_phone_1' => '0917 111 2222',
            'shop_phone_2' => '0999 333 4444',
            'shop_email' => 'hello@irepairs.shop',
            'business_hours' => 'Mon-Sat, 9:00 AM - 6:00 PM',
            'payment_methods_text' => 'Cash, GCash, Maya, or BDO transfer.',
            'maps_embed_url' => 'https://maps.google.com/maps?q=Cotabato+City&z=17&t=m&output=embed',
            'maps_directions_url' => 'https://maps.app.goo.gl/CustomDir123',
            'facebook_page_url' => 'https://www.facebook.com/irepaircotabato',
        ]));

        $response->assertRedirect(route('settings.index'));
        $response->assertSessionHasNoErrors();

        $this->assertSame('3rd Floor, New Plaza, Sinsuat Ave, Cotabato City', setting('shop_address'));
        $this->assertTrue(
            AuditLog::query()
                ->where('category', 'user')
                ->where('action_text', 'like', '%updated shop settings%')
                ->exists()
        );

        $landing = $this->get(route('home'))->assertOk();
        $landing
            ->assertSee('iRepair Cotabato Hub')
            ->assertSee('Fast, transparent repairs with free diagnostics.')
            ->assertSee('3rd Floor, New Plaza, Sinsuat Ave, Cotabato City')
            ->assertSee('Beside City Mall Main Entrance')
            ->assertSee('href="tel:+639171112222"', false)
            ->assertSee('0917 111 2222')
            ->assertSee('href="tel:+639993334444"', false)
            ->assertSee('0999 333 4444')
            ->assertSee('href="mailto:hello@irepairs.shop"', false)
            ->assertSee('Mon-Sat, 9:00 AM - 6:00 PM')
            ->assertSee('Check your device, then pay by Cash, GCash, Maya, or BDO transfer.')
            ->assertSee('https://maps.google.com/maps?q=Cotabato+City&amp;z=17&amp;t=m&amp;output=embed', false)
            ->assertSee('https://maps.app.goo.gl/CustomDir123', false)
            ->assertSee('https://www.facebook.com/irepaircotabato', false);
    }

    public function test_empty_optional_fields_are_hidden_and_empty_payment_methods_falls_back_to_default(): void
    {
        $admin = User::factory()->create(['role' => 'Administrator', 'is_active' => true]);

        $this->actingAs($admin)->post(route('settings.update'), $this->baseSettingsPayload([
            'shop_landmark' => '',
            'shop_phone_1' => '0976 066 6634',
            'shop_phone_2' => '',
            'shop_email' => '',
            'business_hours' => '',
            'payment_methods_text' => '',
            'facebook_page_url' => '',
        ]))->assertRedirect(route('settings.index'));

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Check your device, then pay by Cash, GCash, or bank transfer.')
            ->assertDontSee('Business hours')
            ->assertDontSee('mailto:')
            ->assertDontSee('Facebook');
    }

    public function test_landing_page_shows_a_single_address_once_and_lists_every_branch_address(): void
    {
        $admin = User::factory()->create(['role' => 'Administrator', 'is_active' => true]);
        $mainAddress = '3rd Floor, New Plaza, Sinsuat Ave, Cotabato City';
        $branchAddress = 'Ground Floor, KCC Mall, Gov. Gutierrez Ave, Cotabato City';

        $this->actingAs($admin)->post(route('settings.update'), $this->baseSettingsPayload([
            'shop_addresses' => [$mainAddress],
        ]))->assertRedirect(route('settings.index'));

        $this->assertSame(1, substr_count($this->get(route('home'))->getContent(), '>'.$mainAddress.'<'));

        $this->actingAs($admin)->post(route('settings.update'), $this->baseSettingsPayload([
            'shop_addresses' => [$mainAddress, $branchAddress],
        ]))->assertRedirect(route('settings.index'));

        $this->get(route('home'))->assertOk()->assertSee($branchAddress);
    }

    public function test_invalid_urls_and_emails_are_rejected_and_admin_text_is_escaped(): void
    {
        $admin = User::factory()->create(['role' => 'Administrator', 'is_active' => true]);

        $this->actingAs($admin)->post(route('settings.update'), $this->baseSettingsPayload([
            'maps_embed_url' => 'https://evil.example/iframe',
            'maps_directions_url' => 'javascript:alert(1)',
            'facebook_page_url' => 'not-a-url',
            'shop_email' => 'not-an-email',
        ]))->assertSessionHasErrors([
            'maps_embed_url',
            'maps_directions_url',
            'facebook_page_url',
            'shop_email',
        ]);

        // XSS payload is safely escaped in Blade
        $this->actingAs($admin)->post(route('settings.update'), $this->baseSettingsPayload([
            'shop_tagline' => '<script>alert("xss")</script>Trusted shop',
        ]))->assertSessionHasNoErrors();

        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('<script>alert("xss")</script>', false)
            ->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;Trusted shop', false);
    }
}

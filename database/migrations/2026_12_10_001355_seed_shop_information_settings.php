<?php

use App\Models\ShopSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var array<string, string>
     */
    private const PHASE_TWO_DEFAULTS = [
        'shop_tagline' => 'Phone, tablet, and laptop repair, diagnosed first and quoted before work starts.',
        'shop_address' => '2nd Floor, Padama Building, RH7 Sinsuat Avenue, Cotabato City',
        'shop_landmark' => '',
        'shop_phone_1' => '0976 066 6634',
        'shop_phone_2' => '0927 838 2900',
        'shop_email' => '',
        'business_hours' => '',
        'payment_methods_text' => 'Cash, GCash, or bank transfer.',
        'maps_embed_url' => 'https://maps.google.com/maps?q=iRepair+gadgets+service+center&ll=7.2034593,124.2407189&z=18&t=m&output=embed',
        'maps_directions_url' => 'https://maps.app.goo.gl/PSLCLeA8pGYD4mFk6',
        'facebook_page_url' => '',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('shop_settings')) {
            return;
        }

        $now = now();

        foreach (self::PHASE_TWO_DEFAULTS as $key => $value) {
            if (! DB::table('shop_settings')->where('key', $key)->exists()) {
                DB::table('shop_settings')->insert([
                    'key' => $key,
                    'value' => $value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        ShopSetting::clearCache();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('shop_settings')) {
            return;
        }

        DB::table('shop_settings')
            ->whereIn('key', array_keys(self::PHASE_TWO_DEFAULTS))
            ->delete();

        ShopSetting::clearCache();
    }
};

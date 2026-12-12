<?php

use App\Models\ShopSetting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $storedPassword = DB::table('shop_settings')->where('key', 'mail_password')->value('value');
        if (! is_string($storedPassword) || $storedPassword === '' || $this->isEncrypted($storedPassword)) {
            return;
        }

        DB::table('shop_settings')->where('key', 'mail_password')->update(['value' => Crypt::encryptString($storedPassword)]);
        ShopSetting::clearCache();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $storedPassword = DB::table('shop_settings')->where('key', 'mail_password')->value('value');
        if (! is_string($storedPassword) || ! $this->isEncrypted($storedPassword)) {
            return;
        }

        DB::table('shop_settings')->where('key', 'mail_password')->update(['value' => Crypt::decryptString($storedPassword)]);
        ShopSetting::clearCache();
    }

    private function isEncrypted(string $value): bool
    {
        try {
            Crypt::decryptString($value);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }
};

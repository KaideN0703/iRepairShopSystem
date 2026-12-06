<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('shop_settings')->where('key', 'warranty_days')->where('value', '90')
            ->update(['value' => '7', 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Keep the shop's current policy and any changes made after deployment.
    }
};

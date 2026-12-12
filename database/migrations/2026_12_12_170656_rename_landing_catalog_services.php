<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Old default name => clearer name. Rows an admin already renamed are left alone.
     *
     * @var array<string, string>
     */
    private const RENAMES = [
        'Hanglogo / Auto Restart' => 'Stuck on Logo / Auto Restart',
        'Openline of Wi-Fi' => 'Pocket Wi-Fi Unlock',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (self::RENAMES as $old => $new) {
            DB::table('services')->where('name', $old)->update(['name' => $new]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (self::RENAMES as $old => $new) {
            DB::table('services')->where('name', $new)->update(['name' => $old]);
        }
    }
};

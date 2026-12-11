<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table): void {
            if (! Schema::hasColumn('services', 'price_max')) {
                $table->decimal('price_max', 10, 2)->nullable()->after('estimated_price');
            }
            if (! Schema::hasColumn('services', 'turnaround_text')) {
                $table->string('turnaround_text', 50)->nullable()->after('price_max');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('services', function (Blueprint $table): void {
            $drop = [];
            if (Schema::hasColumn('services', 'turnaround_text')) {
                $drop[] = 'turnaround_text';
            }
            if (Schema::hasColumn('services', 'price_max')) {
                $drop[] = 'price_max';
            }
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};

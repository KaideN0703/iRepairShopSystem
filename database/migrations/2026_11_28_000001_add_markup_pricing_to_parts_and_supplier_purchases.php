<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parts', function (Blueprint $table): void {
            $table->decimal('cost_price', 10, 2)->default(0)->after('supplier_name');
            $table->decimal('markup_percent', 5, 2)->nullable()->after('cost_price');
        });

        DB::table('parts')
            ->where('cost_price', 0)
            ->where('unit_price', '>', 0)
            ->update([
                'cost_price' => DB::raw('unit_price'),
                'markup_percent' => 0,
            ]);

        Schema::table('supplier_purchases', function (Blueprint $table): void {
            $table->foreignId('part_id')->nullable()->after('supplier_id')->constrained('parts')->nullOnDelete();
            $table->decimal('unit_cost', 10, 2)->default(0)->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_purchases', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('part_id');
            $table->dropColumn('unit_cost');
        });

        Schema::table('parts', function (Blueprint $table): void {
            $table->dropColumn(['cost_price', 'markup_percent']);
        });
    }
};

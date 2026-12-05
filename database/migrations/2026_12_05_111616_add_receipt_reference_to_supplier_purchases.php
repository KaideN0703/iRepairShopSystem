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
        Schema::table('supplier_purchases', function (Blueprint $table): void {
            $table->string('receipt_reference', 100)->nullable();
            $table->unique(['supplier_id', 'part_id', 'receipt_reference'], 'supplier_part_receipt_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('supplier_purchases', function (Blueprint $table): void {
            $table->dropUnique('supplier_part_receipt_unique');
            $table->dropColumn('receipt_reference');
        });
    }
};

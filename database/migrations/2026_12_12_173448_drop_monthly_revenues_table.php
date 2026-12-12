<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Revenue is read from paid invoices; this running total was never shown anywhere.
     */
    public function up(): void
    {
        Schema::dropIfExists('monthly_revenues');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::create('monthly_revenues', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month_number');
            $table->string('month_short', 3);
            $table->decimal('amount', 12, 2)->default(0);
            $table->timestamps();
            $table->unique(['year', 'month_number']);
        });
    }
};

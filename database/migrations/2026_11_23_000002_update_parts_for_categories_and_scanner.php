<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parts', function (Blueprint $table): void {
            $table->string('barcode', 100)->nullable()->unique()->after('code');
            $table->string('category', 40)->default('LCD')->index()->after('name');
            $table->string('compatible_model', 255)->nullable()->after('category');
            $table->string('bin_location', 64)->nullable()->after('compatible_model');
        });
    }

    public function down(): void
    {
        Schema::table('parts', function (Blueprint $table): void {
            $table->dropUnique(['barcode']);
            $table->dropColumn(['barcode', 'category', 'compatible_model', 'bin_location']);
        });
    }
};

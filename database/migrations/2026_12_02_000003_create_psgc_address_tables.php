<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('psgc_regions', function (Blueprint $table): void {
            $table->id();
            $table->string('psgc_code', 20)->unique();
            $table->string('name', 160)->index();
            $table->string('short_name', 60)->nullable()->index();
            $table->string('region_code_label', 40)->nullable()->index();
            $table->string('search_keywords', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('psgc_provinces', function (Blueprint $table): void {
            $table->id();
            $table->string('psgc_code', 20)->unique();
            $table->string('name', 160)->index();
            $table->foreignId('region_id')->constrained('psgc_regions')->cascadeOnDelete();
            $table->timestamps();

            $table->index(['region_id', 'name'], 'psgc_provinces_region_name_idx');
        });

        Schema::create('psgc_cities_municipalities', function (Blueprint $table): void {
            $table->id();
            $table->string('psgc_code', 20)->unique();
            $table->string('name', 160)->index();
            $table->string('official_name', 160)->index();
            $table->string('classification', 40)->nullable()->index();
            $table->boolean('is_independent')->default(false)->index();
            $table->string('zip_code', 12)->nullable();
            $table->foreignId('region_id')->constrained('psgc_regions')->cascadeOnDelete();
            $table->foreignId('province_id')->nullable()->constrained('psgc_provinces')->nullOnDelete();
            $table->timestamps();

            $table->index(['region_id', 'province_id', 'name'], 'psgc_cities_region_prov_name_idx');
            $table->index(['region_id', 'is_independent', 'name'], 'psgc_cities_region_indep_name_idx');
        });

        Schema::create('psgc_barangays', function (Blueprint $table): void {
            $table->id();
            $table->string('psgc_code', 20)->unique();
            $table->string('name', 160)->index();
            $table->foreignId('city_municipality_id')->constrained('psgc_cities_municipalities')->cascadeOnDelete();
            $table->timestamps();

            $table->index(['city_municipality_id', 'name'], 'psgc_barangays_city_name_idx');
        });

        Schema::create('psgc_sync_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('dataset_version', 120);
            $table->string('source', 255);
            $table->unsignedInteger('regions_count')->default(0);
            $table->unsignedInteger('provinces_count')->default(0);
            $table->unsignedInteger('cities_municipalities_count')->default(0);
            $table->unsignedInteger('barangays_count')->default(0);
            $table->timestamp('imported_at');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('customers', function (Blueprint $table): void {
            $table->foreignId('region_id')->nullable()->after('address')->constrained('psgc_regions')->nullOnDelete();
            $table->foreignId('province_id')->nullable()->after('region_id')->constrained('psgc_provinces')->nullOnDelete();
            $table->foreignId('city_municipality_id')->nullable()->after('province_id')->constrained('psgc_cities_municipalities')->nullOnDelete();
            $table->foreignId('barangay_id')->nullable()->after('city_municipality_id')->constrained('psgc_barangays')->nullOnDelete();
            $table->string('street_address', 255)->nullable()->after('barangay_id');
            $table->boolean('address_needs_review')->default(false)->after('street_address');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('barangay_id');
            $table->dropConstrainedForeignId('city_municipality_id');
            $table->dropConstrainedForeignId('province_id');
            $table->dropConstrainedForeignId('region_id');
            $table->dropColumn(['street_address', 'address_needs_review']);
        });

        Schema::dropIfExists('psgc_sync_logs');
        Schema::dropIfExists('psgc_barangays');
        Schema::dropIfExists('psgc_cities_municipalities');
        Schema::dropIfExists('psgc_provinces');
        Schema::dropIfExists('psgc_regions');
    }
};

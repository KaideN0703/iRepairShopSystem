<?php

use App\Models\GalleryPost;
use App\Models\RolePermission;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('category', 60)->default('Repair')->index();
            $table->string('description', 500)->nullable();
            $table->decimal('estimated_price', 10, 2)->nullable();
            $table->boolean('is_popular')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('gallery_posts', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('tag', 60)->default('Released');
            $table->string('service_name')->nullable();
            $table->string('image_path');
            $table->text('description')->nullable();
            $table->string('customer_name')->nullable();
            $table->string('social_platform', 40)->nullable();
            $table->string('social_handle', 120)->nullable();
            $table->string('social_post_url', 500)->nullable();
            $table->unsignedTinyInteger('rating')->default(5);
            $table->text('customer_quote')->nullable();
            $table->string('posted_at_label', 60)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('repair_ticket_devices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('repair_ticket_id')->constrained('repair_tickets')->cascadeOnDelete();
            $table->foreignId('device_id')->constrained('devices')->cascadeOnDelete();
            $table->text('problem_description');
            $table->text('physical_condition')->nullable();
            $table->string('status')->default('Received')->index();
            $table->text('findings')->nullable();
            $table->text('recommended_repair')->nullable();
            $table->text('work_performed')->nullable();
            $table->decimal('estimated_cost', 10, 2)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('customer_addresses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->string('label', 60)->default('Home');
            $table->string('address', 500);
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        Service::seedDefaults();
        GalleryPost::seedDefaults();

        // Backfill existing repair tickets into repair_ticket_devices
        $existingTickets = DB::table('repair_tickets')->get([
            'id',
            'device_id',
            'problem_description',
            'physical_condition',
            'status',
            'findings',
            'recommended_repair',
            'work_performed',
            'agreed_estimate',
            'completed_at',
            'created_at',
            'updated_at',
        ]);

        foreach ($existingTickets as $tk) {
            if ($tk->device_id) {
                DB::table('repair_ticket_devices')->insert([
                    'repair_ticket_id' => $tk->id,
                    'device_id' => $tk->device_id,
                    'problem_description' => $tk->problem_description ?? '',
                    'physical_condition' => $tk->physical_condition,
                    'status' => $tk->status ?? 'Received',
                    'findings' => $tk->findings,
                    'recommended_repair' => $tk->recommended_repair,
                    'work_performed' => $tk->work_performed,
                    'estimated_cost' => $tk->agreed_estimate,
                    'completed_at' => $tk->completed_at,
                    'created_at' => $tk->created_at ?? now(),
                    'updated_at' => $tk->updated_at ?? now(),
                ]);
            }
        }

        // Backfill existing customer addresses into customer_addresses
        $existingCustomers = DB::table('customers')->whereNotNull('address')->get(['id', 'address', 'created_at', 'updated_at']);
        foreach ($existingCustomers as $cust) {
            $addr = trim((string) $cust->address);
            if ($addr !== '') {
                DB::table('customer_addresses')->insert([
                    'customer_id' => $cust->id,
                    'label' => 'Primary',
                    'address' => $addr,
                    'is_primary' => true,
                    'created_at' => $cust->created_at ?? now(),
                    'updated_at' => $cust->updated_at ?? now(),
                ]);
            }
        }

        // Enable Inquiries for Technician in existing role_permissions and ensure Services & Gallery rows exist if seeded
        if (DB::table('role_permissions')->exists()) {
            RolePermission::query()->updateOrCreate(
                ['module' => 'Inquiries', 'role' => 'Technician'],
                ['is_allowed' => true]
            );

            foreach (['Services', 'Gallery'] as $mod) {
                foreach (User::ROLES as $role) {
                    RolePermission::query()->firstOrCreate(
                        ['module' => $mod, 'role' => $role],
                        ['is_allowed' => $role === 'Administrator']
                    );
                }
            }

            RolePermission::clearCache();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_addresses');
        Schema::dropIfExists('repair_ticket_devices');
        Schema::dropIfExists('gallery_posts');
        Schema::dropIfExists('services');
    }
};

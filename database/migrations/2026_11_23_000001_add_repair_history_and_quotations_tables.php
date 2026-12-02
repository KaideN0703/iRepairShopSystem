<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_repair_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->foreignId('repair_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reported_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('has_previous_repair', 20)->default('no');
            $table->text('previous_problem')->nullable();
            $table->text('previous_repair_performed')->nullable();
            $table->string('previous_repair_date', 100)->nullable();
            $table->string('previous_repair_provider')->nullable();
            $table->string('is_same_problem', 20)->nullable();
            $table->text('additional_info')->nullable();
            $table->timestamps();
        });

        Schema::create('repair_quotations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('repair_ticket_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('identified_problem')->nullable();
            $table->text('recommended_repair')->nullable();
            $table->text('parts_summary')->nullable();
            $table->decimal('parts_cost', 10, 2)->default(0);
            $table->decimal('labor_cost', 10, 2)->default(0);
            $table->decimal('service_fee', 10, 2)->default(0);
            $table->decimal('discount', 10, 2)->default(0);
            $table->decimal('estimated_total', 10, 2)->default(0);
            $table->text('revision_reason')->nullable();
            $table->string('approval_status', 20)->default('Pending')->index();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('decision_notes')->nullable();
            $table->timestamps();

            $table->unique(['repair_ticket_id', 'version']);
        });

        Schema::table('repair_tickets', function (Blueprint $table): void {
            $table->string('quotation_status', 20)->default('Pending')->after('estimate_agreed')->index();
            $table->decimal('approved_amount', 10, 2)->nullable()->after('quotation_status');
            $table->unsignedInteger('approved_quotation_version')->nullable()->after('approved_amount');
            $table->foreignId('released_by_user_id')->nullable()->after('released_at')->constrained('users')->nullOnDelete();
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->foreignId('approved_quotation_id')->nullable()->after('customer_id')->constrained('repair_quotations')->nullOnDelete();
            $table->foreignId('processed_by_user_id')->nullable()->after('paid_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('processed_by_user_id');
            $table->dropConstrainedForeignId('approved_quotation_id');
        });

        Schema::table('repair_tickets', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('released_by_user_id');
            $table->dropColumn(['quotation_status', 'approved_amount', 'approved_quotation_version']);
        });

        Schema::dropIfExists('repair_quotations');
        Schema::dropIfExists('device_repair_histories');
    }
};

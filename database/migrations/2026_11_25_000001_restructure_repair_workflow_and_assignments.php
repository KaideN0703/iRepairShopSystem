<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('repair_tickets', function (Blueprint $table): void {
            $table->foreignId('received_by_user_id')->nullable()->after('device_id')->constrained('users')->nullOnDelete();
            $table->foreignId('diagnosed_by_user_id')->nullable()->after('received_by_user_id')->constrained('users')->nullOnDelete();
            $table->timestamp('diagnosed_at')->nullable()->after('diagnosed_by_user_id');
            $table->text('physical_condition')->nullable()->after('problem_description');
            $table->text('completion_summary')->nullable()->after('technician_remarks');
            $table->text('work_performed')->nullable()->after('completion_summary');
            $table->text('completion_notes')->nullable()->after('work_performed');
            $table->timestamp('completed_at')->nullable()->after('completion_notes');
            $table->foreignId('completed_by_user_id')->nullable()->after('completed_at')->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable()->after('released_by_user_id');
            $table->foreignId('cancelled_by_user_id')->nullable()->after('cancelled_at')->constrained('users')->nullOnDelete();
            $table->text('cancellation_reason')->nullable()->after('cancelled_by_user_id');
        });

        Schema::table('repair_quotations', function (Blueprint $table): void {
            $table->string('decision_method', 30)->nullable()->after('decided_at');
            $table->text('diagnosis_notes')->nullable()->after('parts_summary');
        });

        Schema::create('repair_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('repair_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('previous_technician_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_technician_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assigned_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->text('reason')->nullable();
            $table->string('status', 20)->default('Active')->index();
            $table->timestamp('assigned_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['repair_ticket_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('repair_assignments');

        Schema::table('repair_quotations', function (Blueprint $table): void {
            $table->dropColumn(['decision_method', 'diagnosis_notes']);
        });

        Schema::table('repair_tickets', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('cancelled_by_user_id');
            $table->dropConstrainedForeignId('completed_by_user_id');
            $table->dropConstrainedForeignId('diagnosed_by_user_id');
            $table->dropConstrainedForeignId('received_by_user_id');
            $table->dropColumn([
                'diagnosed_at',
                'physical_condition',
                'completion_summary',
                'work_performed',
                'completion_notes',
                'completed_at',
                'cancelled_at',
                'cancellation_reason',
            ]);
        });
    }
};

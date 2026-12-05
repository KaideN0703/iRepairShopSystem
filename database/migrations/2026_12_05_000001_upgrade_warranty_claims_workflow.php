<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warranties', function (Blueprint $table): void {
            $table->foreignId('device_id')->nullable()->after('repair_ticket_id')->constrained('devices')->nullOnDelete();
            $table->unsignedSmallInteger('duration_days')->default(7)->after('parts_covered');
        });

        // Backfill device_id and duration_days for existing warranty records without altering their dates
        $existingWarranties = DB::table('warranties')
            ->leftJoin('repair_tickets', 'warranties.repair_ticket_id', '=', 'repair_tickets.id')
            ->select('warranties.id', 'warranties.starts_at', 'warranties.expires_at', 'repair_tickets.device_id')
            ->get();

        foreach ($existingWarranties as $row) {
            $days = 7;
            if ($row->starts_at && $row->expires_at) {
                $diff = (int) round((strtotime((string) $row->expires_at) - strtotime((string) $row->starts_at)) / 86400);
                if ($diff > 0) {
                    $days = min(65535, $diff);
                }
            }

            DB::table('warranties')->where('id', $row->id)->update([
                'device_id' => $row->device_id,
                'duration_days' => $days,
            ]);
        }

        Schema::table('warranty_claims', function (Blueprint $table): void {
            $table->foreignId('device_id')->nullable()->after('repair_ticket_id')->constrained('devices')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable()->after('customer_id');
            $table->foreignId('submitted_by_user_id')->nullable()->after('submitted_at')->constrained('users')->nullOnDelete();
            $table->boolean('is_within_warranty')->default(true)->after('submitted_by_user_id');
            $table->integer('remaining_days_at_submission')->default(0)->after('is_within_warranty');
            $table->boolean('is_expired_exception')->default(false)->after('remaining_days_at_submission');
            $table->text('physical_condition')->nullable()->after('issue_description');
            $table->string('received_accessories', 255)->nullable()->after('physical_condition');

            $table->foreignId('assigned_technician_id')->nullable()->after('status')->constrained('users')->nullOnDelete();
            $table->foreignId('inspected_by_user_id')->nullable()->after('assigned_technician_id')->constrained('users')->nullOnDelete();
            $table->timestamp('inspected_at')->nullable()->after('inspected_by_user_id');
            $table->text('inspection_findings')->nullable()->after('inspected_at');
            $table->string('eligibility_decision', 40)->nullable()->after('inspection_findings');
            $table->text('rejection_reason')->nullable()->after('eligibility_decision');

            $table->string('manager_decision', 40)->nullable()->after('rejection_reason');
            $table->text('manager_notes')->nullable()->after('manager_decision');
            $table->foreignId('manager_decided_by_user_id')->nullable()->after('manager_notes')->constrained('users')->nullOnDelete();
            $table->timestamp('manager_decided_at')->nullable()->after('manager_decided_by_user_id');

            $table->text('work_performed')->nullable()->after('manager_decided_at');
            $table->boolean('qc_passed')->nullable()->after('work_performed');
            $table->text('qc_notes')->nullable()->after('qc_passed');
            $table->foreignId('qc_checked_by_user_id')->nullable()->after('qc_notes')->constrained('users')->nullOnDelete();
            $table->timestamp('qc_checked_at')->nullable()->after('qc_checked_by_user_id');

            $table->decimal('amount_due', 10, 2)->default(0.00)->after('qc_checked_at');
            $table->string('released_to_name', 255)->nullable()->after('amount_due');
            $table->boolean('identity_verified')->default(false)->after('released_to_name');
            $table->boolean('accessories_returned')->default(false)->after('identity_verified');
            $table->boolean('customer_acknowledged')->default(false)->after('accessories_returned');
            $table->text('release_notes')->nullable()->after('customer_acknowledged');
            $table->foreignId('released_by_user_id')->nullable()->after('release_notes')->constrained('users')->nullOnDelete();
            $table->timestamp('released_at')->nullable()->after('released_by_user_id');
            $table->timestamp('closed_at')->nullable()->after('released_at');

            $table->foreignId('converted_repair_order_id')->nullable()->after('closed_at')->constrained('repair_orders')->nullOnDelete();
            $table->foreignId('converted_repair_ticket_id')->nullable()->after('converted_repair_order_id')->constrained('repair_tickets')->nullOnDelete();

            $table->index(['warranty_id', 'status']);
            $table->index(['repair_ticket_id', 'status']);
            $table->index('assigned_technician_id');
        });

        // Backfill device_id and submitted_at on any pre-existing claims
        $existingClaims = DB::table('warranty_claims')
            ->leftJoin('repair_tickets', 'warranty_claims.repair_ticket_id', '=', 'repair_tickets.id')
            ->select('warranty_claims.id', 'warranty_claims.created_at', 'warranty_claims.status', 'repair_tickets.device_id')
            ->get();

        foreach ($existingClaims as $claim) {
            DB::table('warranty_claims')->where('id', $claim->id)->update([
                'device_id' => $claim->device_id,
                'submitted_at' => $claim->created_at,
                'status' => match ($claim->status) {
                    'Open' => 'Pending Inspection',
                    'Resolved' => 'Closed',
                    default => $claim->status,
                },
            ]);
        }

        Schema::create('warranty_claim_parts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warranty_claim_id')->constrained('warranty_claims')->cascadeOnDelete();
            $table->foreignId('part_id')->nullable()->constrained('parts')->nullOnDelete();
            $table->string('part_name', 255);
            $table->string('part_code', 64)->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_cost', 10, 2)->default(0.00);
            $table->decimal('unit_price', 10, 2)->default(0.00);
            $table->foreignId('used_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['warranty_claim_id', 'part_id']);
        });

        Schema::create('warranty_claim_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warranty_claim_id')->constrained('warranty_claims')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name', 255);
            $table->string('previous_status', 60)->nullable();
            $table->string('new_status', 60)->nullable();
            $table->text('event_text');
            $table->timestamps();

            $table->index('warranty_claim_id');
        });

        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->foreignId('warranty_claim_id')->nullable()->after('repair_ticket_id')->constrained('warranty_claims')->nullOnDelete();
            $table->index('warranty_claim_id');
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('warranty_claim_id');
        });

        Schema::dropIfExists('warranty_claim_logs');
        Schema::dropIfExists('warranty_claim_parts');

        Schema::table('warranty_claims', function (Blueprint $table): void {
            $table->dropIndex(['warranty_id', 'status']);
            $table->dropIndex(['repair_ticket_id', 'status']);
            $table->dropIndex(['assigned_technician_id']);
            $table->dropConstrainedForeignId('converted_repair_ticket_id');
            $table->dropConstrainedForeignId('converted_repair_order_id');
            $table->dropConstrainedForeignId('released_by_user_id');
            $table->dropConstrainedForeignId('qc_checked_by_user_id');
            $table->dropConstrainedForeignId('manager_decided_by_user_id');
            $table->dropConstrainedForeignId('inspected_by_user_id');
            $table->dropConstrainedForeignId('assigned_technician_id');
            $table->dropConstrainedForeignId('submitted_by_user_id');
            $table->dropConstrainedForeignId('device_id');
            $table->dropColumn([
                'submitted_at',
                'is_within_warranty',
                'remaining_days_at_submission',
                'is_expired_exception',
                'physical_condition',
                'received_accessories',
                'inspected_at',
                'inspection_findings',
                'eligibility_decision',
                'rejection_reason',
                'manager_decision',
                'manager_notes',
                'manager_decided_at',
                'work_performed',
                'qc_passed',
                'qc_notes',
                'qc_checked_at',
                'amount_due',
                'released_to_name',
                'identity_verified',
                'accessories_returned',
                'customer_acknowledged',
                'release_notes',
                'released_at',
                'closed_at',
            ]);
        });

        Schema::table('warranties', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('device_id');
            $table->dropColumn('duration_days');
        });
    }
};

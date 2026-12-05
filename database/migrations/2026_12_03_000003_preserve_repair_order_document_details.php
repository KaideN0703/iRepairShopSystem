<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('stock_movements', 'repair_operation_key')) {
            Schema::table('stock_movements', function (Blueprint $table): void {
                $table->uuid('repair_operation_key')->nullable()->unique();
            });
        }

        Schema::table('repair_orders', function (Blueprint $table): void {
            $table->json('intake_receipt')->nullable();
        });
        Schema::table('repair_order_releases', function (Blueprint $table): void {
            $table->json('device_receipt')->nullable();
        });
        Schema::table('invoices', function (Blueprint $table): void {
            $table->string('paid_device_label', 500)->nullable();
        });
        Schema::table('repair_tickets', function (Blueprint $table): void {
            $table->timestamp('quality_checked_at')->nullable();
            $table->string('intake_color', 80)->nullable();
            $table->text('intake_notes')->nullable();
            $table->index('released_at');
        });

        DB::table('repair_tickets')
            ->where('ticket_number', 'like', 'JOB-%')
            ->where('status', 'Ready for Pickup')
            ->whereNotNull('completed_at')
            ->whereExists(function ($query): void {
                $query->selectRaw('1')->from('repair_ticket_logs')
                    ->whereColumn('repair_ticket_logs.repair_ticket_id', 'repair_tickets.id')
                    ->where('new_status', 'Ready for Pickup')
                    ->where('event_text', 'like', '%Quality check passed.%');
            })
            ->update(['quality_checked_at' => DB::raw('completed_at')]);
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->dropUnique(['repair_operation_key']);
            $table->dropColumn('repair_operation_key');
        });
        Schema::table('repair_tickets', function (Blueprint $table): void {
            $table->dropIndex(['released_at']);
            $table->dropColumn(['quality_checked_at', 'intake_color', 'intake_notes']);
        });
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropColumn('paid_device_label');
        });
        Schema::table('repair_order_releases', function (Blueprint $table): void {
            $table->dropColumn('device_receipt');
        });
        Schema::table('repair_orders', function (Blueprint $table): void {
            $table->dropColumn('intake_receipt');
        });
    }
};

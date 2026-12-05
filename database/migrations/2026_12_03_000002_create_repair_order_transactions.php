<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repair_order_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('repair_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('processed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('payment_method', 50);
            $table->string('payment_reference')->nullable();
            $table->decimal('amount_received', 12, 2);
            $table->decimal('change_given', 12, 2);
            $table->timestamps();
        });

        Schema::create('repair_order_releases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('repair_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('released_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recipient');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->foreignId('repair_order_payment_id')->nullable()->constrained()->restrictOnDelete();
            $table->index('repair_order_payment_id');
        });
        Schema::table('repair_tickets', function (Blueprint $table): void {
            $table->foreignId('repair_order_release_id')->nullable()->constrained()->restrictOnDelete();
            $table->index('repair_order_release_id');
        });
        Schema::table('repair_ticket_logs', function (Blueprint $table): void {
            $table->string('previous_status')->nullable();
            $table->string('new_status')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('repair_ticket_logs', function (Blueprint $table): void {
            $table->dropColumn(['previous_status', 'new_status']);
        });
        Schema::table('repair_tickets', function (Blueprint $table): void {
            $table->dropIndex(['repair_order_release_id']);
            $table->dropConstrainedForeignId('repair_order_release_id');
        });
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropIndex(['repair_order_payment_id']);
            $table->dropConstrainedForeignId('repair_order_payment_id');
        });
        Schema::dropIfExists('repair_order_releases');
        Schema::dropIfExists('repair_order_payments');
    }
};

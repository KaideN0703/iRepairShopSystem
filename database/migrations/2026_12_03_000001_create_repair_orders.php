<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repair_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('reference_number', 50)->unique();
            $table->char('intake_key', 64)->nullable()->unique();
            $table->foreignId('received_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('repair_tickets', function (Blueprint $table): void {
            $table->foreignId('repair_order_id')->nullable()->constrained()->restrictOnDelete();
            $table->text('intake_accessories')->nullable();
            $table->index(['repair_order_id', 'status']);
        });

        DB::table('repair_orders')->insertUsing(
            ['id', 'customer_id', 'reference_number', 'received_by_user_id', 'created_at', 'updated_at'],
            DB::table('repair_tickets')->select('id', 'customer_id', 'ticket_number', 'received_by_user_id', 'created_at', 'updated_at')
        );

        DB::table('repair_tickets')->update(['repair_order_id' => DB::raw('id')]);
    }

    public function down(): void
    {
        Schema::table('repair_tickets', function (Blueprint $table): void {
            $table->dropIndex(['repair_order_id', 'status']);
            $table->dropConstrainedForeignId('repair_order_id');
            $table->dropColumn('intake_accessories');
        });

        Schema::dropIfExists('repair_orders');
    }
};

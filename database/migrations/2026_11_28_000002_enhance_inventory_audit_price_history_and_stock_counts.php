<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parts', function (Blueprint $table): void {
            $table->boolean('is_price_overridden')->default(false)->after('unit_price');
            $table->string('price_override_reason', 255)->nullable()->after('is_price_overridden');
            $table->softDeletes();
        });

        Schema::create('part_price_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('part_id')->constrained('parts')->cascadeOnDelete();
            $table->decimal('old_cost_price', 10, 2)->default(0);
            $table->decimal('new_cost_price', 10, 2)->default(0);
            $table->decimal('old_markup_percent', 5, 2)->nullable();
            $table->decimal('new_markup_percent', 5, 2)->nullable();
            $table->decimal('old_unit_price', 10, 2)->default(0);
            $table->decimal('new_unit_price', 10, 2)->default(0);
            $table->boolean('is_manual_override')->default(false);
            $table->string('source', 40)->index();
            $table->string('reason', 255)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['part_id', 'created_at']);
        });

        Schema::create('stock_counts', function (Blueprint $table): void {
            $table->id();
            $table->string('reference_number', 40)->unique();
            $table->string('category_scope', 40)->nullable();
            $table->string('status', 20)->default('In Progress')->index();
            $table->text('notes')->nullable();
            $table->foreignId('conducted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_count_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_count_id')->constrained('stock_counts')->cascadeOnDelete();
            $table->foreignId('part_id')->constrained('parts')->cascadeOnDelete();
            $table->unsignedInteger('system_quantity');
            $table->unsignedInteger('counted_quantity')->nullable();
            $table->integer('variance')->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['stock_count_id', 'part_id']);
        });

        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->unsignedInteger('balance_before')->nullable()->after('quantity');
            $table->unsignedInteger('balance_after')->nullable()->after('balance_before');
            $table->decimal('unit_cost', 10, 2)->nullable()->after('balance_after');
            $table->decimal('unit_price', 10, 2)->nullable()->after('unit_cost');
            $table->string('reason', 120)->nullable()->after('supplier_name');
            $table->text('notes')->nullable()->after('reason');
            $table->foreignId('supplier_purchase_id')->nullable()->after('repair_ticket_id')->constrained('supplier_purchases')->nullOnDelete();
            $table->foreignId('stock_count_id')->nullable()->after('supplier_purchase_id')->constrained('stock_counts')->nullOnDelete();

            $table->index(['part_id', 'created_at']);
            $table->index(['type', 'created_at']);
            $table->index('repair_ticket_id');
        });

        Schema::table('repair_ticket_parts', function (Blueprint $table): void {
            $table->decimal('unit_cost', 10, 2)->default(0)->after('part_code');
        });
    }

    public function down(): void
    {
        Schema::table('repair_ticket_parts', function (Blueprint $table): void {
            $table->dropColumn('unit_cost');
        });

        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->dropIndex(['part_id', 'created_at']);
            $table->dropIndex(['type', 'created_at']);
            $table->dropIndex(['repair_ticket_id']);
            $table->dropConstrainedForeignId('stock_count_id');
            $table->dropConstrainedForeignId('supplier_purchase_id');
            $table->dropColumn(['balance_before', 'balance_after', 'unit_cost', 'unit_price', 'reason', 'notes']);
        });

        Schema::dropIfExists('stock_count_items');
        Schema::dropIfExists('stock_counts');
        Schema::dropIfExists('part_price_histories');

        Schema::table('parts', function (Blueprint $table): void {
            $table->dropSoftDeletes();
            $table->dropColumn(['is_price_overridden', 'price_override_reason']);
        });
    }
};

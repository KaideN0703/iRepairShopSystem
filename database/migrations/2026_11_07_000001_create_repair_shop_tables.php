<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('role_permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('module');
            $table->string('role');
            $table->boolean('is_allowed')->default(true);
            $table->timestamps();
            $table->unique(['module', 'role']);
        });

        Schema::create('shop_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('mobile');
            $table->string('mobile_last4', 4)->index();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->timestamps();
        });

        Schema::create('devices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('type')->default('Phone');
            $table->string('brand_model');
            $table->string('serial_imei')->nullable();
            $table->string('accessories')->nullable();
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('contact_number')->nullable();
            $table->string('parts_supplied')->nullable();
            $table->timestamps();
        });

        Schema::create('parts', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('supplier_name')->nullable();
            $table->decimal('unit_price', 10, 2)->default(0);
            $table->unsignedInteger('stock_quantity')->default(0);
            $table->unsignedInteger('reorder_level')->default(2);
            $table->boolean('reorder_requested')->default(false);
            $table->timestamps();
        });

        Schema::create('supplier_purchases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('supplier_name');
            $table->string('part_name')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('total_cost', 10, 2)->default(0);
            $table->string('purchase_date');
            $table->timestamps();
        });

        Schema::create('repair_tickets', function (Blueprint $table): void {
            $table->id();
            $table->string('ticket_number')->unique();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->foreignId('technician_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('problem_description');
            $table->decimal('agreed_estimate', 10, 2)->nullable();
            $table->boolean('estimate_agreed')->default(false);
            $table->string('status')->default('Received')->index();
            $table->date('due_date')->nullable()->index();
            $table->string('due_label')->nullable();
            $table->boolean('powers_on')->default(true);
            $table->boolean('accessories_received')->default(false);
            $table->boolean('sim_sd_removed')->default(false);
            $table->boolean('backup_offered')->default(true);
            $table->text('findings')->nullable();
            $table->text('customer_explanation')->nullable();
            $table->text('recommended_repair')->nullable();
            $table->text('technician_remarks')->nullable();
            $table->decimal('labor_cost', 10, 2)->default(0);
            $table->decimal('service_fee', 10, 2)->default(0);
            $table->decimal('discount', 10, 2)->default(0);
            $table->string('signature_name')->nullable();
            $table->longText('signature_svg_path')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
        });

        Schema::create('repair_ticket_parts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('repair_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('part_id')->nullable()->constrained()->nullOnDelete();
            $table->string('part_name');
            $table->string('part_code')->nullable();
            $table->decimal('unit_price', 10, 2)->default(0);
            $table->unsignedInteger('quantity')->default(1);
            $table->timestamps();
        });

        Schema::create('repair_ticket_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('repair_ticket_id')->constrained()->cascadeOnDelete();
            $table->string('stage');
            $table->string('file_path');
            $table->string('caption')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('repair_ticket_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('repair_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor_name');
            $table->text('event_text');
            $table->timestamps();
        });

        Schema::create('customer_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('repair_ticket_id')->constrained()->cascadeOnDelete();
            $table->string('sender_type');
            $table->string('sender_name');
            $table->text('body');
            $table->string('attachment_path')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamps();
        });

        Schema::create('stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('part_id')->nullable()->constrained()->nullOnDelete();
            $table->string('part_name');
            $table->foreignId('repair_ticket_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ticket_number')->nullable();
            $table->string('type');
            $table->unsignedInteger('quantity');
            $table->string('supplier_name')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->string('invoice_number')->unique();
            $table->foreignId('repair_ticket_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->decimal('subtotal', 10, 2)->default(0);
            $table->decimal('discount', 10, 2)->default(0);
            $table->decimal('total_due', 10, 2)->default(0);
            $table->decimal('amount_received', 10, 2)->default(0);
            $table->decimal('change_given', 10, 2)->default(0);
            $table->string('payment_status')->default('Unpaid')->index();
            $table->string('payment_method')->nullable();
            $table->string('payment_reference')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('invoice_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('repair_ticket_part_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('item_type')->default('addon');
            $table->string('description');
            $table->string('subtitle')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_price', 10, 2)->default(0);
            $table->decimal('amount', 10, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('warranties', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('repair_ticket_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('parts_covered');
            $table->date('starts_at');
            $table->date('expires_at');
            $table->timestamps();
        });

        Schema::create('warranty_claims', function (Blueprint $table): void {
            $table->id();
            $table->string('claim_number')->unique();
            $table->foreignId('warranty_id')->constrained()->cascadeOnDelete();
            $table->foreignId('repair_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->text('issue_description');
            $table->string('status')->default('Open');
            $table->timestamps();
        });

        Schema::create('system_notifications', function (Blueprint $table): void {
            $table->id();
            $table->string('type')->index();
            $table->string('channel')->default('Email');
            $table->text('message');
            $table->foreignId('repair_ticket_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_read')->default(false)->index();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('category')->index();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor_name');
            $table->string('ticket_number')->nullable();
            $table->text('action_text');
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
        });

        Schema::create('database_backups', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('filename');
            $table->string('destination')->default('Local');
            $table->string('size_label');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('monthly_revenues', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month_number');
            $table->string('month_short', 3);
            $table->decimal('amount', 12, 2)->default(0);
            $table->timestamps();
            $table->unique(['year', 'month_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('monthly_revenues');
        Schema::dropIfExists('database_backups');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('system_notifications');
        Schema::dropIfExists('warranty_claims');
        Schema::dropIfExists('warranties');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('customer_messages');
        Schema::dropIfExists('repair_ticket_logs');
        Schema::dropIfExists('repair_ticket_photos');
        Schema::dropIfExists('repair_ticket_parts');
        Schema::dropIfExists('repair_tickets');
        Schema::dropIfExists('supplier_purchases');
        Schema::dropIfExists('parts');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('devices');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('shop_settings');
        Schema::dropIfExists('role_permissions');
    }
};

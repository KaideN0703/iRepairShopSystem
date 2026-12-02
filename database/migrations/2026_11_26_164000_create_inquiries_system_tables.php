<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inquiries', function (Blueprint $table): void {
            $table->id();
            $table->string('reference_number', 32)->unique();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('customer_name');
            $table->string('customer_email')->index();
            $table->string('customer_phone', 40);
            $table->string('device_type', 40)->default('Phone');
            $table->string('device_brand', 100);
            $table->string('device_model', 150);
            $table->string('issue_category', 120);
            $table->text('problem_description');
            $table->string('attachment_path')->nullable();
            $table->string('status', 40)->default('NEW')->index();
            $table->foreignId('converted_repair_id')->nullable()->unique()->constrained('repair_tickets')->nullOnDelete();
            $table->string('access_token_hash', 64)->unique();
            $table->string('otp_code_hash', 64)->nullable();
            $table->timestamp('otp_expires_at')->nullable();
            $table->timestamp('last_activity_at')->useCurrent()->index();
            $table->timestamps();
        });

        Schema::create('inquiry_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inquiry_id')->constrained('inquiries')->cascadeOnDelete();
            $table->string('sender_type', 20);
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('sender_name');
            $table->text('message');
            $table->boolean('is_internal_note')->default(false);
            $table->timestamps();

            $table->index(['inquiry_id', 'created_at']);
        });

        Schema::create('inquiry_message_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inquiry_message_id')->constrained('inquiry_messages')->cascadeOnDelete();
            $table->string('original_filename');
            $table->string('stored_filename');
            $table->string('storage_path');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('inquiry_read_states', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inquiry_id')->constrained('inquiries')->cascadeOnDelete();
            $table->string('participant_type', 20);
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->timestamp('last_read_at')->nullable();
            $table->timestamps();

            $table->unique(['inquiry_id', 'participant_type', 'user_id'], 'inquiry_read_states_unique');
        });

        Schema::create('inquiry_status_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inquiry_id')->constrained('inquiries')->cascadeOnDelete();
            $table->string('previous_status', 40)->nullable();
            $table->string('new_status', 40);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inquiry_status_histories');
        Schema::dropIfExists('inquiry_read_states');
        Schema::dropIfExists('inquiry_message_attachments');
        Schema::dropIfExists('inquiry_messages');
        Schema::dropIfExists('inquiries');
    }
};

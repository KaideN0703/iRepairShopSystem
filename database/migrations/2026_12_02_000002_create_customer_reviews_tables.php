<?php

use App\Models\RolePermission;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('customer_reviews')) {
            Schema::create('customer_reviews', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->foreignId('repair_ticket_id')->unique()->constrained('repair_tickets')->cascadeOnDelete();
                $table->unsignedTinyInteger('rating');
                $table->text('feedback')->nullable();
                $table->boolean('publication_consent')->default(false);
                $table->string('status', 20)->default('Pending')->index();
                $table->string('moderation_reason', 500)->nullable();
                $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('moderated_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('review_images')) {
            Schema::create('review_images', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('customer_review_id')->constrained('customer_reviews')->cascadeOnDelete();
                $table->string('image_path', 500);
                $table->unsignedTinyInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        // Preserve existing valid customer ratings from customer_messages without dropping legacy records
        if (Schema::hasTable('customer_messages') && Schema::hasTable('repair_tickets')) {
            $legacyRatedMessages = DB::table('customer_messages')
                ->join('repair_tickets', 'repair_tickets.id', '=', 'customer_messages.repair_ticket_id')
                ->where('customer_messages.sender_type', 'customer')
                ->whereNotNull('customer_messages.rating')
                ->whereBetween('customer_messages.rating', [1, 5])
                ->orderByDesc('customer_messages.id')
                ->get([
                    'customer_messages.id',
                    'customer_messages.repair_ticket_id',
                    'repair_tickets.customer_id',
                    'customer_messages.rating',
                    'customer_messages.body',
                    'customer_messages.attachment_path',
                    'customer_messages.created_at',
                    'customer_messages.updated_at',
                ]);

            $seenTickets = [];
            foreach ($legacyRatedMessages as $msg) {
                $ticketId = (int) $msg->repair_ticket_id;
                if (isset($seenTickets[$ticketId])) {
                    continue;
                }
                $seenTickets[$ticketId] = true;

                if (DB::table('customer_reviews')->where('repair_ticket_id', $ticketId)->exists()) {
                    continue;
                }

                $body = trim((string) ($msg->body ?? ''));
                if (preg_match('/^Rated\s+[1-5]\/5\s+stars\.$/i', $body) === 1 || $body === 'Photo attached.') {
                    $body = '';
                }

                $reviewId = DB::table('customer_reviews')->insertGetId([
                    'customer_id' => $msg->customer_id,
                    'repair_ticket_id' => $ticketId,
                    'rating' => (int) $msg->rating,
                    'feedback' => $body !== '' ? $body : null,
                    'publication_consent' => true,
                    'status' => 'Published',
                    'moderation_reason' => 'Migrated existing customer portal rating',
                    'moderated_by' => null,
                    'moderated_at' => $msg->created_at ?? now(),
                    'created_at' => $msg->created_at ?? now(),
                    'updated_at' => $msg->updated_at ?? now(),
                ]);

                $attPath = trim((string) ($msg->attachment_path ?? ''));
                if ($attPath !== '') {
                    DB::table('review_images')->insert([
                        'customer_review_id' => $reviewId,
                        'image_path' => $attPath,
                        'sort_order' => 0,
                        'created_at' => $msg->created_at ?? now(),
                        'updated_at' => $msg->updated_at ?? now(),
                    ]);
                }
            }
        }

        // Update role permissions: replace Gallery module with Customer reviews (Administrator & Shop Manager)
        if (Schema::hasTable('role_permissions') && DB::table('role_permissions')->exists()) {
            DB::table('role_permissions')->where('module', 'Gallery')->delete();

            foreach (User::ROLES as $role) {
                RolePermission::query()->updateOrCreate(
                    ['module' => 'Customer reviews', 'role' => $role],
                    ['is_allowed' => in_array($role, ['Administrator', 'Shop Manager'], true)]
                );
            }

            RolePermission::clearCache();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('review_images');
        Schema::dropIfExists('customer_reviews');

        if (Schema::hasTable('role_permissions') && DB::table('role_permissions')->exists()) {
            DB::table('role_permissions')->where('module', 'Customer reviews')->delete();

            foreach (User::ROLES as $role) {
                RolePermission::query()->firstOrCreate(
                    ['module' => 'Gallery', 'role' => $role],
                    ['is_allowed' => $role === 'Administrator']
                );
            }

            RolePermission::clearCache();
        }
    }
};

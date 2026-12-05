<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customers')) {
            Schema::table('customers', function (Blueprint $table): void {
                if (! Schema::hasColumn('customers', 'mobile_normalized')) {
                    $table->string('mobile_normalized', 30)->nullable()->after('mobile');
                    $table->index('mobile_normalized', 'customers_mobile_normalized_idx');
                }
                if (Schema::hasColumn('customers', 'email')) {
                    $table->index('email', 'customers_email_idx');
                }
            });

            DB::table('customers')->select(['id', 'mobile'])->orderBy('id')->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    $digits = preg_replace('/\D+/', '', (string) $row->mobile) ?? '';
                    if (strlen($digits) === 11 && str_starts_with($digits, '09')) {
                        $digits = '63'.substr($digits, 1);
                    } elseif (strlen($digits) === 10 && str_starts_with($digits, '9')) {
                        $digits = '63'.$digits;
                    }
                    DB::table('customers')
                        ->where('id', $row->id)
                        ->update(['mobile_normalized' => $digits !== '' ? substr($digits, 0, 30) : null]);
                }
            });
        }

        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'deleted_at')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('notification_reads')) {
            Schema::create('notification_reads', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('system_notification_id')->constrained('system_notifications')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamp('read_at')->useCurrent();

                $table->unique(['system_notification_id', 'user_id'], 'notification_reads_unique');
                $table->index('user_id', 'notification_reads_user_idx');
            });
        }

        if (Schema::hasTable('inquiries')) {
            Schema::table('inquiries', function (Blueprint $table): void {
                if (! Schema::hasColumn('inquiries', 'otp_attempts')) {
                    $table->unsignedTinyInteger('otp_attempts')->default(0)->after('otp_expires_at');
                }
                if (! Schema::hasColumn('inquiries', 'access_token_expires_at')) {
                    $table->timestamp('access_token_expires_at')->nullable()->after('access_token_encrypted');
                }
            });
        }

        if (Schema::hasTable('repair_tickets')) {
            Schema::table('repair_tickets', function (Blueprint $table): void {
                if (Schema::hasColumn('repair_tickets', 'status')) {
                    $table->index('status', 'repair_tickets_status_idx');
                }
                if (Schema::hasColumn('repair_tickets', 'quotation_status')) {
                    $table->index('quotation_status', 'repair_tickets_quotation_status_idx');
                }
                if (Schema::hasColumn('repair_tickets', 'released_at')) {
                    $table->index('released_at', 'repair_tickets_released_at_idx');
                }
            });
        }

        if (Schema::hasTable('devices')) {
            Schema::table('devices', function (Blueprint $table): void {
                if (Schema::hasColumn('devices', 'serial_imei')) {
                    $table->index('serial_imei', 'devices_serial_imei_idx');
                }
            });
        }

        if (Schema::hasTable('audit_logs')) {
            Schema::table('audit_logs', function (Blueprint $table): void {
                if (Schema::hasColumn('audit_logs', 'category')) {
                    $table->index('category', 'audit_logs_category_idx');
                }
                if (Schema::hasColumn('audit_logs', 'ticket_number')) {
                    $table->index('ticket_number', 'audit_logs_ticket_number_idx');
                }
            });
        }

        if (Schema::hasTable('warranties')) {
            Schema::table('warranties', function (Blueprint $table): void {
                if (Schema::hasColumn('warranties', 'expires_at')) {
                    $table->index('expires_at', 'warranties_expires_at_idx');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('warranties')) {
            Schema::table('warranties', function (Blueprint $table): void {
                $table->dropIndex('warranties_expires_at_idx');
            });
        }

        if (Schema::hasTable('audit_logs')) {
            Schema::table('audit_logs', function (Blueprint $table): void {
                $table->dropIndex('audit_logs_category_idx');
                $table->dropIndex('audit_logs_ticket_number_idx');
            });
        }

        if (Schema::hasTable('devices')) {
            Schema::table('devices', function (Blueprint $table): void {
                $table->dropIndex('devices_serial_imei_idx');
            });
        }

        if (Schema::hasTable('repair_tickets')) {
            Schema::table('repair_tickets', function (Blueprint $table): void {
                $table->dropIndex('repair_tickets_status_idx');
                $table->dropIndex('repair_tickets_quotation_status_idx');
                $table->dropIndex('repair_tickets_released_at_idx');
            });
        }

        if (Schema::hasTable('inquiries')) {
            Schema::table('inquiries', function (Blueprint $table): void {
                if (Schema::hasColumn('inquiries', 'access_token_expires_at')) {
                    $table->dropColumn('access_token_expires_at');
                }
                if (Schema::hasColumn('inquiries', 'otp_attempts')) {
                    $table->dropColumn('otp_attempts');
                }
            });
        }

        Schema::dropIfExists('notification_reads');

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'deleted_at')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropSoftDeletes();
            });
        }

        if (Schema::hasTable('customers')) {
            Schema::table('customers', function (Blueprint $table): void {
                if (Schema::hasColumn('customers', 'email')) {
                    $table->dropIndex('customers_email_idx');
                }
                if (Schema::hasColumn('customers', 'mobile_normalized')) {
                    $table->dropIndex('customers_mobile_normalized_idx');
                    $table->dropColumn('mobile_normalized');
                }
            });
        }
    }
};

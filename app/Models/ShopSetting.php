<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['key', 'value'])]
class ShopSetting extends Model
{
    public static function getValue(string $key, mixed $default = null): mixed
    {
        $setting = static::query()->where('key', $key)->first();

        return $setting !== null ? $setting->value : $default;
    }

    public static function setValue(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value !== null ? (string) $value : null]
        );
    }

    public static function normalizeSmtpHost(?string $host): string
    {
        $cleaned = strtolower(trim((string) $host));
        $cleaned = (string) preg_replace('#^(https?|smtps?|tls|ssl)://#i', '', $cleaned);
        $cleaned = rtrim($cleaned, '/');

        if (in_array($cleaned, ['smt.gmail.com', 'smt@gmail.com', 'smtp@gmail.com', 'gmail.com'], true)
            || str_ends_with($cleaned, '@gmail.com')) {
            return 'smtp.gmail.com';
        }

        return $cleaned;
    }

    /**
     * @return array<string, string>
     */
    public static function allKeyed(): array
    {
        $defaults = [
            'shop_name' => 'iRepair Gadget Service Center',
            'branch_name' => '',
            'shop_addresses' => json_encode(['2nd Floor, Padama Building, RH7 Sinsuat Avenue, Cotabato City']) ?: '[]',
            'contact_number' => '+63 917 555 0192',
            'notify_in_system' => '1',
            'notification_channel' => 'Email',
            'warranty_days' => (string) Warranty::DEFAULT_DURATION_DAYS,
            'default_reorder_level' => '2',
            'default_part_markup_percent' => '10',
            'mail_mailer' => (string) config('mail.env_defaults.mailer', 'log'),
            'mail_host' => (string) config('mail.env_defaults.host', '127.0.0.1'),
            'mail_port' => (string) config('mail.env_defaults.port', '2525'),
            'mail_username' => (string) config('mail.env_defaults.username', ''),
            'mail_password' => (string) config('mail.env_defaults.password', ''),
            'mail_encryption' => (string) config('mail.env_defaults.encryption', 'tls'),
            'mail_from_address' => (string) config('mail.env_defaults.from_address', 'noreply@irepair.com'),
            'mail_from_name' => (string) config('mail.env_defaults.from_name', 'iRepair Gadget Service Center'),
            'backup_auto_enabled' => '1',
            'backup_auto_time' => '02:00',
            'backup_auto_channel' => 'email',
            'backup_auto_email' => (string) config('mail.env_defaults.backup_email', 'irepairshop2026@gmail.com'),
            'backup_retention_days' => '30',
            'backup_last_run_at' => '',
            'backup_last_status' => 'Never run',
            'backup_last_channel' => '',
            'backup_last_error' => '',
        ];

        $stored = static::query()->pluck('value', 'key')->all();
        $merged = array_merge($defaults, array_filter($stored, fn ($v): bool => $v !== null));

        foreach (['mail_mailer', 'mail_host', 'mail_port', 'mail_encryption', 'mail_from_address', 'mail_from_name'] as $mailKey) {
            if (($merged[$mailKey] ?? '') === '') {
                $merged[$mailKey] = $defaults[$mailKey];
            }
        }

        if (! empty($merged['mail_host'])) {
            $merged['mail_host'] = static::normalizeSmtpHost($merged['mail_host']);
        }

        return $merged;
    }

    /**
     * @return list<string>
     */
    public static function shopAddressesList(): array
    {
        $raw = static::getValue('shop_addresses');
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $clean = array_values(array_filter(array_map(static fn ($v): string => trim((string) $v), $decoded)));
                if ($clean !== []) {
                    return $clean;
                }
            }
        }

        return ['2nd Floor, Padama Building, RH7 Sinsuat Avenue, Cotabato City'];
    }
}

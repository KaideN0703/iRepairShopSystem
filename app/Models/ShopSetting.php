<?php

namespace App\Models;

use App\Support\BusinessHours;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

#[Fillable(['key', 'value'])]
class ShopSetting extends Model
{
    public const CACHE_KEY = 'shop_settings.all_stored';

    public const DEFAULT_ADDRESS = '2nd Floor, Padama Building, RH7 Sinsuat Avenue, Cotabato City';

    public const DEFAULT_PAYMENT_METHODS = 'Cash, GCash, or bank transfer.';

    public const DEFAULT_MAPS_EMBED_URL = 'https://maps.google.com/maps?q=iRepair+gadgets+service+center&ll=7.2034593,124.2407189&z=18&t=m&output=embed';

    public const DEFAULT_MAPS_DIRECTIONS_URL = 'https://maps.app.goo.gl/PSLCLeA8pGYD4mFk6';

    protected static function booted(): void
    {
        static::saved(static fn () => static::clearCache());
        static::deleted(static fn () => static::clearCache());
    }

    public static function clearCache(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable) {
            // Ignore cache driver unavailability during bootstrap/testing
        }
    }

    /**
     * @return array<string, ?string>
     */
    public static function cachedStored(): array
    {
        try {
            if (! Schema::hasTable('shop_settings')) {
                return [];
            }

            /** @var array<string, ?string> $stored */
            $stored = Cache::remember(
                self::CACHE_KEY,
                now()->addHours(6),
                static fn (): array => static::query()->pluck('value', 'key')->all()
            );

            return $stored;
        } catch (Throwable) {
            return [];
        }
    }

    public static function getValue(string $key, mixed $default = null): mixed
    {
        $stored = static::cachedStored();

        if (! array_key_exists($key, $stored) || $stored[$key] === null) {
            return $default;
        }

        return $stored[$key];
    }

    public static function setValue(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value !== null ? (string) $value : null]
        );

        static::clearCache();
    }

    public static function isSafeMapsEmbedUrl(?string $url): bool
    {
        $trimmed = trim((string) $url);
        if ($trimmed === '') {
            return false;
        }

        $parsed = parse_url($trimmed);
        if (! is_array($parsed)) {
            return false;
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host = strtolower((string) ($parsed['host'] ?? ''));

        if ($scheme !== 'https') {
            return false;
        }

        return in_array($host, ['maps.google.com', 'www.google.com', 'google.com'], true);
    }

    public static function isValidMessengerUrl(?string $url): bool
    {
        $trimmed = trim((string) $url);
        if ($trimmed === '') {
            return false;
        }

        if (filter_var($trimmed, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $parsed = parse_url($trimmed);
        if (! is_array($parsed)) {
            return false;
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host = strtolower((string) ($parsed['host'] ?? ''));
        $path = trim((string) ($parsed['path'] ?? ''), '/');

        return $scheme === 'https' && $host === 'm.me' && $path !== '';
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
            'shop_tagline' => 'Phone, tablet, and laptop repair, diagnosed first and quoted before work starts.',
            'branch_name' => '',
            'shop_address' => self::DEFAULT_ADDRESS,
            'shop_addresses' => json_encode([self::DEFAULT_ADDRESS]) ?: '[]',
            'shop_landmark' => '',
            'contact_number' => '+63 917 555 0192',
            'shop_phone_1' => '0976 066 6634',
            'shop_phone_2' => '0927 838 2900',
            'shop_email' => '',
            'business_hours' => '',
            'business_hours_schedule' => '',
            'warranty_text' => '',
            'payment_methods_text' => self::DEFAULT_PAYMENT_METHODS,
            'maps_embed_url' => self::DEFAULT_MAPS_EMBED_URL,
            'maps_directions_url' => self::DEFAULT_MAPS_DIRECTIONS_URL,
            'facebook_page_url' => '',
            'messenger_url' => '',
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

        $stored = static::cachedStored();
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

        $single = trim((string) static::getValue('shop_address', ''));
        if ($single !== '') {
            return [$single];
        }

        return [self::DEFAULT_ADDRESS];
    }

    public static function primaryAddress(): string
    {
        return static::shopAddressesList()[0] ?? self::DEFAULT_ADDRESS;
    }

    /**
     * @return array<string, array{closed: bool, open: string, close: string}>
     */
    public static function businessHoursSchedule(): array
    {
        return BusinessHours::normalize(static::getValue('business_hours_schedule', ''));
    }

    public static function formattedBusinessHours(): string
    {
        $summary = BusinessHours::formatSummary(static::businessHoursSchedule());
        if ($summary !== '') {
            return $summary;
        }

        return trim((string) static::getValue('business_hours', ''));
    }
}

<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;

class BusinessHours
{
    public const TIMEZONE = 'Asia/Manila';

    /**
     * Ordered Monday through Sunday.
     *
     * @var array<string, array{short: string, full: string, iso: int}>
     */
    public const DAYS = [
        'mon' => ['short' => 'Mon', 'full' => 'Monday', 'iso' => 1],
        'tue' => ['short' => 'Tue', 'full' => 'Tuesday', 'iso' => 2],
        'wed' => ['short' => 'Wed', 'full' => 'Wednesday', 'iso' => 3],
        'thu' => ['short' => 'Thu', 'full' => 'Thursday', 'iso' => 4],
        'fri' => ['short' => 'Fri', 'full' => 'Friday', 'iso' => 5],
        'sat' => ['short' => 'Sat', 'full' => 'Saturday', 'iso' => 6],
        'sun' => ['short' => 'Sun', 'full' => 'Sunday', 'iso' => 7],
    ];

    /**
     * @return array<string, array{closed: bool, open: string, close: string}>
     */
    public static function emptySchedule(): array
    {
        $schedule = [];
        foreach (array_keys(self::DAYS) as $day) {
            $schedule[$day] = [
                'closed' => false,
                'open' => '',
                'close' => '',
            ];
        }

        return $schedule;
    }

    /**
     * Parse raw JSON or array input into a normalized Mon–Sun schedule.
     *
     * @param  string|array<string, mixed>|null  $raw
     * @return array<string, array{closed: bool, open: string, close: string}>
     */
    public static function normalize(string|array|null $raw): array
    {
        $decoded = [];
        if (is_string($raw) && trim($raw) !== '') {
            $parsed = json_decode($raw, true);
            if (is_array($parsed)) {
                $decoded = $parsed;
            }
        } elseif (is_array($raw)) {
            $decoded = $raw;
        }

        $schedule = self::emptySchedule();
        foreach (array_keys(self::DAYS) as $day) {
            $entry = $decoded[$day] ?? null;
            if (! is_array($entry)) {
                continue;
            }

            $closed = filter_var($entry['closed'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $open = self::sanitizeTime($entry['open'] ?? '');
            $close = self::sanitizeTime($entry['close'] ?? '');

            $schedule[$day] = [
                'closed' => $closed,
                'open' => $closed ? '' : $open,
                'close' => $closed ? '' : $close,
            ];
        }

        return $schedule;
    }

    /**
     * Whether at least one day has a valid open–close interval.
     *
     * @param  array<string, array{closed: bool, open: string, close: string}>  $schedule
     */
    public static function hasHours(array $schedule): bool
    {
        foreach (array_keys(self::DAYS) as $day) {
            $entry = $schedule[$day] ?? null;
            if (! is_array($entry) || ! empty($entry['closed'])) {
                continue;
            }
            $openMin = self::toMinutes($entry['open'] ?? '');
            $closeMin = self::toMinutes($entry['close'] ?? '');
            if ($openMin !== null && $closeMin !== null && $closeMin > $openMin) {
                return true;
            }
        }

        return false;
    }

    /**
     * Format a normalized schedule into grouped ranges, e.g. "Mon–Sat 9:00 AM – 6:00 PM, Sun Closed".
     * Returns an empty string if no valid open hours are configured.
     *
     * @param  array<string, array{closed: bool, open: string, close: string}>  $schedule
     */
    public static function formatSummary(array $schedule): string
    {
        if (! self::hasHours($schedule)) {
            return '';
        }

        $dayKeys = array_keys(self::DAYS);
        $groups = [];

        foreach ($dayKeys as $day) {
            $entry = $schedule[$day] ?? ['closed' => true, 'open' => '', 'close' => ''];
            $openMin = ! empty($entry['closed']) ? null : self::toMinutes($entry['open'] ?? '');
            $closeMin = ! empty($entry['closed']) ? null : self::toMinutes($entry['close'] ?? '');

            $label = ($openMin !== null && $closeMin !== null && $closeMin > $openMin)
                ? self::formatTime($entry['open']).' – '.self::formatTime($entry['close'])
                : 'Closed';

            $lastIndex = count($groups) - 1;
            if ($lastIndex >= 0 && $groups[$lastIndex]['label'] === $label) {
                $groups[$lastIndex]['end'] = $day;
            } else {
                $groups[] = [
                    'start' => $day,
                    'end' => $day,
                    'label' => $label,
                ];
            }
        }

        $parts = [];
        foreach ($groups as $group) {
            $startShort = self::DAYS[$group['start']]['short'];
            $endShort = self::DAYS[$group['end']]['short'];
            $dayRange = $group['start'] === $group['end']
                ? $startShort
                : "{$startShort}–{$endShort}";
            $parts[] = "{$dayRange} {$group['label']}";
        }

        return implode(', ', $parts);
    }

    /**
     * Compute live Open/Closed status in Asia/Manila.
     * Returns null when no schedule is configured.
     *
     * @param  array<string, array{closed: bool, open: string, close: string}>  $schedule
     * @return array{is_open: bool, label: string}|null
     */
    public static function status(array $schedule, ?CarbonInterface $now = null): ?array
    {
        if (! self::hasHours($schedule)) {
            return null;
        }

        $manilaNow = ($now ? Carbon::instance($now) : Carbon::now(self::TIMEZONE))->timezone(self::TIMEZONE);
        $dayKeys = array_keys(self::DAYS);
        $todayIndex = $manilaNow->dayOfWeekIso - 1; // 0 = mon .. 6 = sun
        $nowMinutes = ($manilaNow->hour * 60) + $manilaNow->minute;

        $todayKey = $dayKeys[$todayIndex];
        $today = $schedule[$todayKey] ?? ['closed' => true, 'open' => '', 'close' => ''];
        $todayOpen = empty($today['closed']) ? self::toMinutes($today['open'] ?? '') : null;
        $todayClose = empty($today['closed']) ? self::toMinutes($today['close'] ?? '') : null;

        if ($todayOpen !== null && $todayClose !== null && $todayClose > $todayOpen) {
            if ($nowMinutes >= $todayOpen && $nowMinutes < $todayClose) {
                return [
                    'is_open' => true,
                    'label' => 'Open now · until '.self::formatTime($today['close']),
                ];
            }

            if ($nowMinutes < $todayOpen) {
                return [
                    'is_open' => false,
                    'label' => 'Closed · opens today '.self::formatTime($today['open']),
                ];
            }
        }

        for ($offset = 1; $offset <= 7; $offset++) {
            $nextKey = $dayKeys[($todayIndex + $offset) % 7];
            $nextEntry = $schedule[$nextKey] ?? ['closed' => true, 'open' => '', 'close' => ''];
            $nextOpen = empty($nextEntry['closed']) ? self::toMinutes($nextEntry['open'] ?? '') : null;
            $nextClose = empty($nextEntry['closed']) ? self::toMinutes($nextEntry['close'] ?? '') : null;

            if ($nextOpen !== null && $nextClose !== null && $nextClose > $nextOpen) {
                $shortDay = self::DAYS[$nextKey]['short'];

                return [
                    'is_open' => false,
                    'label' => "Closed · opens {$shortDay} ".self::formatTime($nextEntry['open']),
                ];
            }
        }

        return null;
    }

    public static function sanitizeTime(mixed $value): string
    {
        $trimmed = trim((string) $value);
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $trimmed) === 1) {
            return $trimmed;
        }

        return '';
    }

    public static function toMinutes(string $time): ?int
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $matches) !== 1) {
            return null;
        }

        return ((int) $matches[1] * 60) + (int) $matches[2];
    }

    public static function formatTime(string $time): string
    {
        $minutes = self::toMinutes($time);
        if ($minutes === null) {
            return $time;
        }

        $hour24 = intdiv($minutes, 60);
        $min = $minutes % 60;
        $ampm = $hour24 >= 12 ? 'PM' : 'AM';
        $hour12 = $hour24 % 12;
        if ($hour12 === 0) {
            $hour12 = 12;
        }

        return sprintf('%d:%02d %s', $hour12, $min, $ampm);
    }
}

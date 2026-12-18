<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Sri Lanka time for people, UTC in the database.
 *
 * Times are stored in the app timezone (UTC). Everything a person sees or picks ("today",
 * a date filter, the date in a Waybill ID) is in config('ceylon.display_timezone'),
 * Asia/Colombo by default. The day helpers return UTC instants, ready for queries.
 */
final class LocalTime
{
    public static function tz(): string
    {
        return (string) config('ceylon.display_timezone', 'Asia/Colombo');
    }

    /** Now, in Sri Lanka time (for display and date codes, not for queries). */
    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::tz());
    }

    /** Today's date in Sri Lanka, e.g. "2026-12-17". */
    public static function date(): string
    {
        return self::now()->toDateString();
    }

    /** "Ymd" of a moment (default now) in Sri Lanka: the date part of WAY-, BATCH-, SET- codes. */
    public static function dayCode(?DateTimeInterface $at = null, string $format = 'Ymd'): string
    {
        return CarbonImmutable::instance($at ?? now())->setTimezone(self::tz())->format($format);
    }

    /** The UTC instant at which a Sri Lanka day starts. Accepts "Y-m-d" or any moment in that day. */
    public static function startOfDay(DateTimeInterface|string|null $day = null): CarbonImmutable
    {
        $date = match (true) {
            $day === null => self::date(),
            is_string($day) => CarbonImmutable::parse($day)->toDateString(),
            default => CarbonImmutable::instance($day)->setTimezone(self::tz())->toDateString(),
        };

        return CarbonImmutable::parse($date, self::tz())->startOfDay()->setTimezone(config('app.timezone'));
    }

    /** Start of today in Sri Lanka, as a UTC instant. */
    public static function today(): CarbonImmutable
    {
        return self::startOfDay();
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} [start, start of next day) in UTC */
    public static function dayRange(DateTimeInterface|string|null $day = null): array
    {
        $start = self::startOfDay($day);

        return [$start, $start->addDay()];
    }

    /** SQL for the Sri Lanka date of a UTC timestamp column (for GROUP BY day). */
    public static function dateSql(string $column): string
    {
        $minutes = (int) self::now()->utcOffset();

        return match (DB::connection()->getDriverName()) {
            'sqlite' => "DATE({$column}, '{$minutes} minutes')",
            'pgsql' => "DATE({$column} + INTERVAL '{$minutes} minutes')",
            default => "DATE(DATE_ADD({$column}, INTERVAL {$minutes} MINUTE))",
        };
    }
}

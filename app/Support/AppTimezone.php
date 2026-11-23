<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Operational display timezone used to anchor "today" across Dashboard, Content, Analytics,
 * Schedule, and daily metric/cache windows.
 */
final class AppTimezone
{
    public const DEFAULT = 'Asia/Makassar';

    public static function name(): string
    {
        $configured = config('app.display_timezone', self::DEFAULT);

        return is_string($configured) && $configured !== '' ? $configured : self::DEFAULT;
    }

    public static function now(): CarbonInterface
    {
        return now(self::name());
    }

    public static function todayString(): string
    {
        return self::now()->toDateString();
    }
}

<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;

class TimezoneHelper
{
    public static function displayTimezone(): string
    {
        return (string) config('polls.display_timezone', 'Asia/Aqtau');
    }

    public static function toDisplay(?CarbonInterface $utcDate): ?Carbon
    {
        if ($utcDate === null) {
            return null;
        }

        return Carbon::instance($utcDate)->setTimezone(self::displayTimezone());
    }

    public static function formatDisplay(?CarbonInterface $utcDate, string $format = 'd.m.Y H:i'): string
    {
        $display = self::toDisplay($utcDate);

        return $display ? $display->format($format) : '—';
    }

    public static function formatForInput(?CarbonInterface $utcDate): string
    {
        $display = self::toDisplay($utcDate);

        return $display ? $display->format('Y-m-d\TH:i') : '';
    }

    public static function parseDisplayInputToUtc(?string $value): ?Carbon
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return Carbon::parse($value, self::displayTimezone())->setTimezone('UTC');
    }

    /**
     * Converts an inclusive YYYY-MM-DD date boundary from display timezone (Asia/Aqtau) to UTC.
     */
    public static function parseDateBoundaryToUtc(?string $date, bool $endOfDay): ?Carbon
    {
        if ($date === null || trim($date) === '') {
            return null;
        }

        $dt = Carbon::createFromFormat('Y-m-d', trim($date), self::displayTimezone());

        if ($dt === false) {
            return null;
        }

        return ($endOfDay ? $dt->endOfDay() : $dt->startOfDay())->setTimezone('UTC');
    }
}

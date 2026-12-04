<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Timestamps are stored in UTC and shown in the time of central Mexico.
 */
final class LocalTime
{
    public const TIMEZONE = 'America/Mexico_City';

    /**
     * "3 dic. 2026, 17:05"
     */
    public static function format(DateTimeInterface $at): string
    {
        return CarbonImmutable::instance($at)
            ->setTimezone(self::TIMEZONE)
            ->settings(['locale' => 'es_MX'])
            ->isoFormat('D MMM YYYY, H:mm');
    }

    /**
     * "18 dic. 2026", for a calendar date such as a quote's validity. A date
     * has no time of day, so it is printed as stored, without converting it.
     */
    public static function formatDate(DateTimeInterface $date): string
    {
        return CarbonImmutable::instance($date)
            ->settings(['locale' => 'es_MX'])
            ->isoFormat('D MMM YYYY');
    }

    /**
     * Today's date in central Mexico, as "2026-12-03".
     */
    public static function today(): string
    {
        return self::daysFromToday(0);
    }

    /**
     * The date that many days after today in central Mexico.
     */
    public static function daysFromToday(int $days): string
    {
        return CarbonImmutable::now(self::TIMEZONE)->addDays($days)->toDateString();
    }
}

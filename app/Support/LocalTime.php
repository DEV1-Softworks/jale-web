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
}

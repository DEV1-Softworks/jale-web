<?php

declare(strict_types=1);

use App\Support\LocalTime;

it('shows a UTC timestamp in the time of central Mexico', function (string $utc, string $expected): void {
    expect(LocalTime::format(new DateTimeImmutable($utc, new DateTimeZone('UTC'))))->toBe($expected);
})->with([
    'an afternoon' => ['2026-12-03 23:05:00', '3 dic. 2026, 17:05'],
    'after midnight in UTC is still the day before' => ['2026-12-04 02:30:00', '3 dic. 2026, 20:30'],
    'a single-digit hour' => ['2026-07-01 15:00:00', '1 jul. 2026, 9:00'],
]);

it('prints a calendar date without shifting it', function (string $date, string $expected): void {
    expect(LocalTime::formatDate(new DateTimeImmutable($date, new DateTimeZone('UTC'))))->toBe($expected);
})->with([
    ['2026-12-18', '18 dic. 2026'],
    ['2027-01-01', '1 ene. 2027'],
]);

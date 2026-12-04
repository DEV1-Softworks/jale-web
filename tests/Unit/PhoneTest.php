<?php

declare(strict_types=1);

use App\Support\Phone;

it('reads a Mexican number however a person types it', function (string $input): void {
    expect(Phone::normalize($input))->toBe('5512345678');
})->with([
    'ten digits' => ['5512345678'],
    'spaces' => ['55 1234 5678'],
    'hyphens' => ['55-1234-5678'],
    'parentheses' => ['(55) 1234 5678'],
    'dots' => ['55.1234.5678'],
    'country code with a plus' => ['+52 55 1234 5678'],
    'country code without a plus' => ['52 55 1234 5678'],
    'the old mobile prefix' => ['+52 1 55 1234 5678'],
    'surrounding spaces' => ["  5512345678\n"],
]);

it('refuses what is not a Mexican number', function (string $input): void {
    expect(Phone::normalize($input))->toBeNull();
})->with([
    'empty' => [''],
    'too short' => ['551234567'],
    'too long' => ['55123456789'],
    'letters' => ['55 1234 abcd'],
    'another country' => ['+1 415 555 2671'],
    'a plus in the middle' => ['55+12345678'],
    'arabic-indic digits' => ['٥٥١٢٣٤٥٦٧٨'],
]);

it('masks all but the first two and the last two digits', function (string $phone, string $expected): void {
    expect(Phone::mask($phone))->toBe($expected);
})->with([
    'ten digits' => ['5512345678', '55 •••• ••78'],
    'with a country code' => ['525512345678', '55 •••• ••78'],
    'formatted' => ['55 1234 5678', '55 •••• ••78'],
    'not a full number shows nothing' => ['12345', '•• •••• ••••'],
    'empty' => ['', '•• •••• ••••'],
]);

it('never leaves the middle digits in a masked number', function (): void {
    expect(Phone::mask('5512345678'))->not->toContain('1234')->not->toContain('3456');
});

it('adds the country code for WhatsApp links', function (): void {
    expect(Phone::international('5512345678'))->toBe('525512345678');
});

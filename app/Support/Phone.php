<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Mexican phone numbers: 10 digits, stored without a country code.
 *
 * A number is shown in full only to the person who typed it. Everywhere else
 * (lists, emails, receipts, logs) it goes through mask().
 */
final class Phone
{
    public const COUNTRY_CODE = '52';

    /**
     * The 10 national digits of what a person typed, or null when it is not a
     * Mexican number. Accepts spaces, hyphens, dots, parentheses and the
     * prefixes "+52", "52" and the old mobile "521".
     */
    public static function normalize(string $input): ?string
    {
        $digits = preg_replace('/[\s().\-]/', '', $input) ?? '';

        if (str_starts_with($digits, '+')) {
            $digits = substr($digits, 1);

            if (! str_starts_with($digits, self::COUNTRY_CODE)) {
                return null;
            }
        }

        if (preg_match('/^\d+$/D', $digits) !== 1) {
            return null;
        }

        if (strlen($digits) === 13 && str_starts_with($digits, self::COUNTRY_CODE.'1')) {
            $digits = substr($digits, 3);
        } elseif (strlen($digits) === 12 && str_starts_with($digits, self::COUNTRY_CODE)) {
            $digits = substr($digits, 2);
        }

        return strlen($digits) === 10 ? $digits : null;
    }

    /**
     * "55 •••• ••78": the first two and the last two digits.
     */
    public static function mask(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';

        if (strlen($digits) < 10) {
            return '•• •••• ••••';
        }

        return substr($digits, -10, 2).' •••• ••'.substr($digits, -2);
    }

    /**
     * The number with its country code and no plus sign, as wa.me expects.
     */
    public static function international(string $phone): string
    {
        return self::COUNTRY_CODE.$phone;
    }
}

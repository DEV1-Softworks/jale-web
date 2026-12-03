<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * Mexican pesos as integer centavos.
 *
 * Every amount in Jale is an integer number of centavos, from the form to the
 * database to Pey. This class is the only place that turns centavos into text
 * and text into centavos, and it never uses a float.
 */
final class Money
{
    public const CURRENCY = 'MXN';

    /**
     * The largest amount accepted from a form: 999,999,999,999.99 pesos.
     */
    public const MAX_CENTAVOS = 99_999_999_999_999;

    /**
     * Pesos with an optional `$`, thousands separators only in groups of
     * three, and at most two decimals.
     */
    private const PATTERN = '/^(?<pesos>\d{1,3}(?:,\d{3})+|\d+)(?:\.(?<centavos>\d{1,2}))?$/D';

    /**
     * For people: "$1,234.50".
     */
    public static function format(int $centavos): string
    {
        return ($centavos < 0 ? '-$' : '$').self::group(self::pesos($centavos)).'.'.self::fraction($centavos);
    }

    /**
     * For form inputs and APIs: "1234.50", without symbol or separators.
     */
    public static function toDecimal(int $centavos): string
    {
        return ($centavos < 0 ? '-' : '').self::pesos($centavos).'.'.self::fraction($centavos);
    }

    /**
     * Reads what a person typed, such as "1,234.50", "$1234.5" or "80".
     *
     * @throws InvalidArgumentException when the text is not an amount in pesos
     */
    public static function parse(string $input): int
    {
        return self::tryParse($input)
            ?? throw new InvalidArgumentException('The value is not an amount in pesos with at most two decimals.');
    }

    /**
     * Like parse(), but answers null instead of throwing.
     *
     * Negative amounts, more than two decimals and misplaced separators are
     * refused rather than corrected: guessing an amount is worse than asking
     * for it again.
     */
    public static function tryParse(string $input): ?int
    {
        $text = (string) preg_replace('/\s+/u', '', $input);
        if (str_starts_with($text, '$')) {
            $text = substr($text, 1);
        }

        if (preg_match(self::PATTERN, $text, $match) !== 1) {
            return null;
        }

        $pesos = ltrim(str_replace(',', '', $match['pesos']), '0');
        if (strlen($pesos) > 12) {
            return null;
        }

        return (int) $pesos * 100 + (int) str_pad($match['centavos'] ?? '', 2, '0');
    }

    /**
     * A percentage of an amount, rounded half-up to the centavo. Used for the
     * deposit of a quote.
     *
     * @throws InvalidArgumentException when the amount is negative or the percentage is outside 0–100
     */
    public static function percentage(int $centavos, int $percent): int
    {
        if ($centavos < 0 || $centavos > self::MAX_CENTAVOS) {
            throw new InvalidArgumentException('The amount must be between 0 and '.self::MAX_CENTAVOS.' centavos.');
        }

        if ($percent < 0 || $percent > 100) {
            throw new InvalidArgumentException('The percentage must be between 0 and 100.');
        }

        return intdiv($centavos * $percent + 50, 100);
    }

    private static function pesos(int $centavos): string
    {
        return (string) intdiv(abs($centavos), 100);
    }

    private static function fraction(int $centavos): string
    {
        return str_pad((string) (abs($centavos) % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * "1234567" becomes "1,234,567".
     */
    private static function group(string $digits): string
    {
        return strrev(implode(',', str_split(strrev($digits), 3)));
    }
}

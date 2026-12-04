<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Translated lines for PHP code that needs a string.
 *
 * __() may return an array (when the key names a whole file) or null, so a
 * caller that needs a string would have to check every time.
 */
final class Text
{
    /**
     * @param  array<string, string>  $replace
     */
    public static function translate(string $key, array $replace = []): string
    {
        $line = __($key, $replace);

        return is_string($line) ? $line : $key;
    }
}

<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\Text;
use Closure;
use Dev1\Pey\Validation\Clabe;
use Illuminate\Contracts\Validation\ValidationRule;
use SensitiveParameter;

/**
 * A CLABE: 18 digits with a correct check digit, as the SDK validates it.
 */
final readonly class ClabeNumber implements ValidationRule
{
    public function validate(string $attribute, #[SensitiveParameter] mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! Clabe::isValid($value)) {
            $fail(Text::translate('Check the CLABE: it has 18 digits and this one is not valid.'));
        }
    }
}

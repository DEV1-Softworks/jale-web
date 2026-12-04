<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\Money;
use App\Support\Text;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An amount of pesos as a person types it ("1,250.50"), greater than zero and
 * no larger than the given maximum.
 */
final readonly class MoneyAmount implements ValidationRule
{
    public function __construct(private int $maxCentavos) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $centavos = is_string($value) || is_int($value) ? Money::tryParse((string) $value) : null;

        if ($centavos === null) {
            $fail(Text::translate('Write :attribute as an amount, like 1,250.50.'));

            return;
        }

        if ($centavos < 1) {
            $fail(Text::translate(':Attribute must be greater than zero.'));

            return;
        }

        if ($centavos > $this->maxCentavos) {
            $fail(Text::translate(':Attribute cannot be more than :max.', ['max' => Money::format($this->maxCentavos)]));
        }
    }
}

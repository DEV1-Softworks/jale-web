<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Support\Text;
use DomainException;

/**
 * A charge cannot be asked for right now. The message is written for the
 * client and shown on the quote's public page; it never repeats anything
 * Pey answered.
 */
final class PaymentException extends DomainException
{
    public static function nothingToPay(): self
    {
        return new self(Text::translate('There is nothing to pay on this quote right now.'));
    }

    public static function workerCannotCharge(string $workerName): self
    {
        return new self(Text::translate(':name cannot take CoDi payments here yet. Let them know.', ['name' => $workerName]));
    }

    public static function needsTheWorker(string $workerName): self
    {
        return new self(Text::translate('A payment on this quote needs to be reviewed. Write to :name before paying again.', ['name' => $workerName]));
    }

    public static function tooManyAttempts(string $workerName): self
    {
        return new self(Text::translate('Too many charges were requested for this quote. Write to :name to sort it out.', ['name' => $workerName]));
    }
}

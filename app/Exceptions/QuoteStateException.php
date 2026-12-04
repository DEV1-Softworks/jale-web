<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Support\Text;
use DomainException;

/**
 * The quote is not in a state that allows what was asked. The message is
 * written for the worker and shown to them.
 */
final class QuoteStateException extends DomainException
{
    public static function notEditable(): self
    {
        return new self(Text::translate('This quote can no longer be edited.'));
    }

    public static function notSendable(): self
    {
        return new self(Text::translate('This quote can no longer be sent.'));
    }

    public static function validityPassed(): self
    {
        return new self(Text::translate('The validity date has passed. Edit the quote and choose a new date before sending it.'));
    }

    public static function notCancellable(): self
    {
        return new self(Text::translate('This quote can no longer be cancelled.'));
    }
}

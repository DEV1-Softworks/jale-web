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

    /**
     * For the client, on the public page.
     */
    public static function notAcceptable(): self
    {
        return new self(Text::translate('This quote can no longer be accepted.'));
    }

    /**
     * For the client, on the public page.
     */
    public static function expiredForClient(): self
    {
        return new self(Text::translate('This quote has expired. Ask for a new one.'));
    }

    public static function notCancellable(): self
    {
        return new self(Text::translate('This quote can no longer be cancelled.'));
    }

    public static function chargeInProgress(): self
    {
        return new self(Text::translate('Your client has a charge in progress. Wait until it is paid or it expires before cancelling.'));
    }

    public static function balanceNotRequestable(): self
    {
        return new self(Text::translate('You can ask for the balance once the deposit is paid.'));
    }
}

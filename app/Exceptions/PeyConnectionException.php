<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Support\Text;
use DomainException;

/**
 * A worker's Pey account could not be connected or checked. The message is
 * written for the worker and shown to them; it never carries a credential.
 */
final class PeyConnectionException extends DomainException
{
    public static function keyRejected(): self
    {
        return new self(Text::translate('Pey did not accept that key. Check that you copied it whole and try again.'));
    }

    public static function unreachableBeforeSaving(): self
    {
        return new self(Text::translate('We could not reach Pey to check your key, so nothing was saved. Try again in a few minutes.'));
    }

    public static function unreachable(): self
    {
        return new self(Text::translate('We could not reach Pey. Try again in a few minutes.'));
    }
}

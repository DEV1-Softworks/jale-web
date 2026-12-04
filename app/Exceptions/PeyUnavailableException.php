<?php

declare(strict_types=1);

namespace App\Exceptions;

use Dev1\Pey\Exception\PeyException;
use RuntimeException;

/**
 * Pey could not be asked about a transaction, so nothing was changed.
 *
 * It says which kind of failure and nothing else: the SDK's own message can
 * repeat what Pey answered, and this one ends up in the log.
 */
final class PeyUnavailableException extends RuntimeException
{
    public static function from(PeyException $e): self
    {
        $status = $e->httpStatus();

        return new self(sprintf(
            'Pey could not be asked about a transaction (%s, %s).',
            class_basename($e),
            $status === null ? 'no answer' : 'HTTP '.$status,
        ));
    }
}

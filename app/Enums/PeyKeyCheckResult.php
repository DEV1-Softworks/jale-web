<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What Pey answered when a worker's key was tried on a read call.
 */
enum PeyKeyCheckResult: string
{
    case Accepted = 'accepted';

    /** Pey answered 401 or 403: the key is wrong, revoked or not allowed. */
    case Rejected = 'rejected';

    /** No usable answer: nothing is known about the key. */
    case Unreachable = 'unreachable';
}

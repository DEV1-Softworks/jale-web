<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Text;

/**
 * Why a charge failed, when it is certain that Pey created nothing.
 */
enum PaymentFailure: string
{
    /** Pey no longer accepts the worker's key. */
    case KeyRejected = 'key_rejected';

    /** Pey, or the checks made before sending, refused the request. */
    case Refused = 'refused';

    /**
     * What the client reads. It never repeats what Pey answered.
     */
    public function messageForClient(): string
    {
        return Text::translate('payments.failure.'.$this->value);
    }
}

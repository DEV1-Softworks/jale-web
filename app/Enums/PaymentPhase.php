<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Text;

/**
 * What a person is told about a charge. It is the stored status, with
 * `pending` told apart by what is happening to it.
 */
enum PaymentPhase: string
{
    /** The request to Pey is on its way. */
    case Sending = 'sending';

    /** Pey has it and the client can pay it. */
    case Waiting = 'waiting';

    /** Its time passed. Nothing has confirmed yet that nobody paid it. */
    case Lapsed = 'lapsed';

    /** The request left and no answer came back: the charge may exist. */
    case Unknown = 'unknown';

    case Paid = 'paid';
    case Expired = 'expired';
    case Failed = 'failed';
    case AmountMismatch = 'amount_mismatch';

    public function label(): string
    {
        return Text::translate('payments.phase.'.$this->value);
    }

    /**
     * Something can still change without anyone asking for a new charge.
     */
    public function isOpen(): bool
    {
        return $this === self::Sending || $this === self::Waiting || $this === self::Unknown;
    }

    /**
     * The client may ask for a charge again.
     */
    public function allowsAnother(): bool
    {
        return $this === self::Lapsed || $this === self::Expired || $this === self::Failed;
    }
}

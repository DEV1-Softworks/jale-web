<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Text;

/**
 * Where a charge is in its life. Only a confirmation with Pey makes one
 * `paid` or `amount_mismatch`; a webhook alone never does.
 */
enum PaymentStatus: string
{
    /** Asked from Pey, or about to be, and not paid yet. */
    case Pending = 'pending';

    case Paid = 'paid';

    /** Its time passed and Pey confirmed that nobody paid it. */
    case Expired = 'expired';

    /** Pey refused it, or it never left: there is nothing to pay. */
    case Failed = 'failed';

    /** Pey reports a payment of another amount. The quote does not advance. */
    case AmountMismatch = 'amount_mismatch';

    public function label(): string
    {
        return Text::translate('payments.status.'.$this->value);
    }

    public function isFinal(): bool
    {
        return $this !== self::Pending;
    }
}

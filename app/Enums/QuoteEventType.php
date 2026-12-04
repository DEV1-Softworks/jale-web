<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Text;

/**
 * What can happen to a quote. Each one is a line in its timeline.
 */
enum QuoteEventType: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Sent = 'sent';
    case Viewed = 'viewed';
    case Accepted = 'accepted';
    case Cancelled = 'cancelled';

    /** The client asked for a charge. */
    case PaymentRequested = 'payment_requested';

    /** Pey refused a charge, or it never left. */
    case PaymentFailed = 'payment_failed';

    /** A charge was sent and no answer came back. */
    case PaymentUnconfirmed = 'payment_unconfirmed';

    /** Pey confirmed a charge as paid, and the quote moved on. */
    case PaymentPaid = 'payment_paid';

    /** Pey reports a payment of another amount. The quote did not move. */
    case PaymentAmountMismatch = 'payment_amount_mismatch';

    /** A payment arrived that the quote was not waiting for. */
    case PaymentUnexpected = 'payment_unexpected';

    /** A charge's time passed and Pey confirmed that nobody paid it. */
    case PaymentExpired = 'payment_expired';

    /** The worker asked for the balance. */
    case BalanceRequested = 'balance_requested';

    public function label(): string
    {
        return Text::translate('quotes.event.'.$this->value);
    }
}

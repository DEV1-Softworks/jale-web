<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Text;

/**
 * Where a quote is in its life: draft → sent → accepted → deposit_paid →
 * balance_requested → paid, or cancelled or expired along the way.
 * Labels live in lang/es_MX/quotes.php.
 */
enum QuoteStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Accepted = 'accepted';
    case DepositPaid = 'deposit_paid';
    case BalanceRequested = 'balance_requested';
    case Paid = 'paid';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function label(): string
    {
        return Text::translate('quotes.status.'.$this->value);
    }

    /**
     * The worker may change the quote until the client accepts it.
     */
    public function isEditable(): bool
    {
        return $this === self::Draft || $this === self::Sent;
    }

    /**
     * The link can be sent, or sent again, while the client has not answered.
     */
    public function isSendable(): bool
    {
        return $this === self::Draft || $this === self::Sent;
    }

    /**
     * A quote can be cancelled until money has been paid on it.
     */
    public function isCancellable(): bool
    {
        return $this === self::Draft || $this === self::Sent || $this === self::Accepted;
    }

    /**
     * The client said yes, and the quote is still alive or fully paid.
     */
    public function isAccepted(): bool
    {
        return $this === self::Accepted
            || $this === self::DepositPaid
            || $this === self::BalanceRequested
            || $this === self::Paid;
    }

    /**
     * Nothing more happens to a quote in one of these states.
     */
    public function isFinal(): bool
    {
        return $this === self::Paid || $this === self::Cancelled || $this === self::Expired;
    }
}

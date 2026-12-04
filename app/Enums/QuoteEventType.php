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

    public function label(): string
    {
        return Text::translate('quotes.event.'.$this->value);
    }
}

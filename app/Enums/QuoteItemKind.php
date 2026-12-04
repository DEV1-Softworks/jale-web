<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Text;

enum QuoteItemKind: string
{
    case Labor = 'labor';
    case Material = 'material';

    public function label(): string
    {
        return Text::translate('quotes.kind.'.$this->value);
    }
}

<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Text;

enum PeyConnectionStatus: string
{
    /** Pey accepted the key the last time it was checked. */
    case Connected = 'connected';

    /** Pey answered that the stored key is no longer valid. */
    case Rejected = 'rejected';

    public function label(): string
    {
        return Text::translate('pey.status.'.$this->value);
    }
}

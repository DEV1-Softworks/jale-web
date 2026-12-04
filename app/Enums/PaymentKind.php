<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Text;

/**
 * Which part of a quote a charge is for. Labels live in
 * lang/es_MX/payments.php.
 */
enum PaymentKind: string
{
    /** Paid when the client accepts, before the work starts. */
    case Deposit = 'deposit';

    /** The rest, paid when the worker asks for it. */
    case Balance = 'balance';

    public function label(): string
    {
        return Text::translate('payments.kind.'.$this->value);
    }
}

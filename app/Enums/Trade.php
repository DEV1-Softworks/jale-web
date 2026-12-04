<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Text;

/**
 * What a worker does. Labels live in lang/es_MX/trades.php.
 */
enum Trade: string
{
    case Mechanics = 'mecanica';
    case Carpentry = 'carpinteria';
    case Cleaning = 'limpieza';
    case Plumbing = 'plomeria';
    case Electricity = 'electricidad';
    case Other = 'otro';

    public function label(): string
    {
        return Text::translate('trades.'.$this->value);
    }
}

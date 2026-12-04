<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\QuoteItemKind;

/**
 * One validated line of a quote, with its price already in centavos.
 */
final readonly class QuoteItemData
{
    public function __construct(
        public string $description,
        public QuoteItemKind $kind,
        public int $quantity,
        public int $unitPriceCentavos,
    ) {}

    public function totalCentavos(): int
    {
        return $this->quantity * $this->unitPriceCentavos;
    }
}

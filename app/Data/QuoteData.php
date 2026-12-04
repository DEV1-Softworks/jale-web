<?php

declare(strict_types=1);

namespace App\Data;

use App\Support\Money;

/**
 * A validated quote form. The totals are computed here, on the server, from
 * the items: nothing the browser calculated is trusted or saved.
 */
final readonly class QuoteData
{
    /**
     * @param  list<QuoteItemData>  $items
     */
    public function __construct(
        public string $title,
        public string $clientName,
        public string $clientPhone,
        public ?string $notes,
        public string $validUntil,
        public int $depositPercent,
        public array $items,
    ) {}

    public function totalCentavos(): int
    {
        return array_sum(array_map(static fn (QuoteItemData $item): int => $item->totalCentavos(), $this->items));
    }

    /**
     * The deposit, rounded half-up to the centavo.
     */
    public function depositCentavos(): int
    {
        return Money::percentage($this->totalCentavos(), $this->depositPercent);
    }

    /**
     * What is left after the deposit, so the two always add up to the total.
     */
    public function balanceCentavos(): int
    {
        return $this->totalCentavos() - $this->depositCentavos();
    }
}

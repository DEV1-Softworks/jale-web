<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\QuoteItemKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a quote: labor or material, a quantity and a unit price.
 */
#[Fillable(['position', 'description', 'kind', 'quantity', 'unit_price_centavos'])]
final class QuoteItem extends Model
{
    public const MAX_QUANTITY = 9_999;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => QuoteItemKind::class,
            'position' => 'integer',
            'quantity' => 'integer',
            'unit_price_centavos' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Quote, $this>
     */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    public function totalCentavos(): int
    {
        return $this->quantity * $this->unit_price_centavos;
    }
}

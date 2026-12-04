<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\QuoteEventType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One line of a quote's timeline. Append-only: a row is written once and
 * never changed or deleted.
 */
#[Fillable(['type', 'meta'])]
final class QuoteEvent extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        self::updating(static fn (): never => throw new LogicException('Quote events are append-only: they cannot be changed.'));
        self::deleting(static fn (): never => throw new LogicException('Quote events are append-only: they cannot be deleted.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => QuoteEventType::class,
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Quote, $this>
     */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }
}

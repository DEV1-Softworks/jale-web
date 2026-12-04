<?php

declare(strict_types=1);

namespace App\Models;

use App\Data\QuoteData;
use App\Enums\QuoteEventType;
use App\Enums\QuoteStatus;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\Phone;
use App\Support\Text;
use Database\Factories\QuoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A quote a worker sends to one client. `token` is its public identifier:
 * the client opens /q/{token} with no account.
 */
#[Fillable(['title', 'client_name', 'client_phone', 'notes', 'valid_until', 'deposit_percent'])]
final class Quote extends Model
{
    /** @use HasFactory<QuoteFactory> */
    use HasFactory, HasUlids;

    /**
     * Pey accepts a CoDi push of at most $1,000,000.00, so no quote is
     * larger than that.
     */
    public const MAX_TOTAL_CENTAVOS = 1_000_000_00;

    public const MAX_ITEMS = 30;

    public const DEFAULT_DEPOSIT_PERCENT = 50;

    public const DEFAULT_VALIDITY_DAYS = 15;

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['token'];
    }

    public function getRouteKeyName(): string
    {
        return 'token';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => QuoteStatus::class,
            'valid_until' => 'immutable_date',
            'deposit_percent' => 'integer',
            'total_centavos' => 'integer',
            'deposit_centavos' => 'integer',
            'balance_centavos' => 'integer',
            'sent_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'viewed_at' => 'datetime',
            'accepted_at' => 'datetime',
            'privacy_accepted_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function worker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return HasMany<QuoteItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(QuoteItem::class)->orderBy('position');
    }

    /**
     * The timeline, oldest first.
     *
     * @return HasMany<QuoteEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(QuoteEvent::class)->orderBy('id');
    }

    public function record(QuoteEventType $type): QuoteEvent
    {
        return $this->events()->create(['type' => $type]);
    }

    /**
     * Writes a validated form into the quote and replaces its items. The
     * totals come from the items, in centavos. Call it inside a transaction.
     */
    public function applyData(QuoteData $data): void
    {
        $this->fill([
            'title' => $data->title,
            'client_name' => $data->clientName,
            'client_phone' => $data->clientPhone,
            'notes' => $data->notes,
            'valid_until' => $data->validUntil,
            'deposit_percent' => $data->depositPercent,
        ]);

        $this->total_centavos = $data->totalCentavos();
        $this->deposit_centavos = $data->depositCentavos();
        $this->balance_centavos = $data->balanceCentavos();
        $this->save();

        $this->items()->delete();

        foreach ($data->items as $position => $item) {
            $this->items()->create([
                'position' => $position,
                'description' => $item->description,
                'kind' => $item->kind,
                'quantity' => $item->quantity,
                'unit_price_centavos' => $item->unitPriceCentavos,
            ]);
        }
    }

    /**
     * The validity date has passed, in the time of central Mexico. A quote
     * is valid through the whole of its last day.
     */
    public function validityHasPassed(): bool
    {
        return $this->valid_until->toDateString() < LocalTime::today();
    }

    /**
     * Opens WhatsApp on a chat with the client, with the message written.
     */
    public function whatsappUrl(): string
    {
        $message = Text::translate('Hi :name, here is the quote for ":title", for :total. Open it and accept it here: :url', [
            'name' => $this->client_name,
            'title' => $this->title,
            'total' => Money::format($this->total_centavos),
            'url' => $this->publicUrl(),
        ]);

        return 'https://wa.me/'.Phone::international($this->client_phone).'?text='.rawurlencode($message);
    }

    public function maskedClientPhone(): string
    {
        return Phone::mask($this->client_phone);
    }

    /**
     * The phone the client typed when they accepted, masked: the worker's
     * pages and the public page are read by people who did not type it.
     */
    public function maskedAcceptedPhone(): ?string
    {
        return $this->accepted_phone === null ? null : Phone::mask($this->accepted_phone);
    }

    /**
     * The client can still say yes: the quote was sent, nobody answered
     * it and its validity has not passed.
     */
    public function canBeAccepted(): bool
    {
        return $this->status === QuoteStatus::Sent && ! $this->validityHasPassed();
    }

    /**
     * What the client is told: the quote expired, or nobody answered it
     * before its validity passed.
     */
    public function hasExpiredForClient(): bool
    {
        return $this->status === QuoteStatus::Expired
            || ($this->status === QuoteStatus::Sent && $this->validityHasPassed());
    }

    /**
     * The link the client opens.
     */
    public function publicUrl(): string
    {
        return route('public-quote.show', ['publicQuote' => $this->token]);
    }
}

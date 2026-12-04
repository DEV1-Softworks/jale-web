<?php

declare(strict_types=1);

namespace App\Models;

use App\Data\QuoteData;
use App\Enums\PaymentKind;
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
use Illuminate\Support\Str;

/**
 * A quote a worker sends to one client. `token` is its public identifier:
 * the client opens /q/{token} with no account. `receipt_token` is the
 * identifier of its receipt, /r/{receipt_token}, which shows the agreement
 * and the payments and lets nobody act on the quote.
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
        return ['token', 'receipt_token'];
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

    /**
     * The charges asked for this quote, oldest first.
     *
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('id');
    }

    /**
     * Adds a line to the timeline. $meta holds identifiers and codes only,
     * never a phone, a name or anything Pey answered.
     *
     * @param  array<string, string>  $meta
     */
    public function record(QuoteEventType $type, array $meta = []): QuoteEvent
    {
        return $this->events()->create(['type' => $type, 'meta' => $meta === [] ? null : $meta]);
    }

    /**
     * What the client can pay now: the deposit once they accepted, the
     * balance once the worker asked for it. Otherwise nothing.
     */
    /**
     * Pey confirmed this charge when the quote was not waiting for it: the
     * part was already paid by another charge, or the quote was closed.
     * The timeline says so; the client may have paid twice.
     */
    public function paidUnexpectedly(Payment $payment): bool
    {
        return $this->events->contains(static function (QuoteEvent $event) use ($payment): bool {
            $meta = $event->meta ?? [];

            return $event->type === QuoteEventType::PaymentUnexpected
                && ($meta['payment'] ?? null) === $payment->ulid
                && ! isset($meta['transaction']);
        });
    }

    public function payableKind(): ?PaymentKind
    {
        $kind = match ($this->status) {
            QuoteStatus::Accepted => PaymentKind::Deposit,
            QuoteStatus::BalanceRequested => PaymentKind::Balance,
            default => null,
        };

        return $kind !== null && $this->amountFor($kind) > 0 ? $kind : null;
    }

    public function amountFor(PaymentKind $kind): int
    {
        return $kind === PaymentKind::Deposit ? $this->deposit_centavos : $this->balance_centavos;
    }

    /**
     * The next thing to happen is the client's: reading, accepting or
     * paying. The worker's page asks again every few seconds meanwhile.
     */
    public function awaitsTheClient(): bool
    {
        return $this->status === QuoteStatus::Sent
            || $this->status === QuoteStatus::Accepted
            || $this->status === QuoteStatus::BalanceRequested;
    }

    /**
     * Changes whenever something a page shows about the quote changes: its
     * status, the client opening it, or what is happening to a charge. A
     * page compares it with the one it was drawn with. It reveals nothing.
     */
    public function stateFingerprint(): string
    {
        $parts = [$this->status->value, (string) $this->viewed_at?->getTimestamp()];

        foreach ($this->payments as $payment) {
            $parts[] = $payment->ulid.':'.$payment->phase()->value;
        }

        return substr(hash('sha256', implode('|', $parts)), 0, 16);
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

    /**
     * Opens WhatsApp on a chat with the client, to tell them the balance
     * can be paid. It goes to the phone they accepted with.
     */
    public function balanceWhatsappUrl(): string
    {
        $message = Text::translate('Hi :name, the work for ":title" is done. The balance is :balance. Pay it with CoDi here: :url', [
            'name' => $this->accepted_name ?? $this->client_name,
            'title' => $this->title,
            'balance' => Money::format($this->balance_centavos),
            'url' => $this->publicUrl(),
        ]);

        return 'https://wa.me/'.Phone::international($this->accepted_phone ?? $this->client_phone).'?text='.rawurlencode($message);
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
     * A receipt exists once the client accepted: before that there is no
     * agreement to show.
     */
    public function hasReceipt(): bool
    {
        return $this->accepted_at !== null;
    }

    public function receiptUrl(): string
    {
        return route('receipt.show', ['receipt' => $this->receipt_token]);
    }

    /**
     * A short number to tell one receipt from another, on paper or by
     * phone: the end of the receipt's own token.
     */
    public function receiptNumber(): string
    {
        return Str::upper(Str::substr($this->receipt_token, -8));
    }

    /**
     * Opens WhatsApp on a chat with the client, with the receipt's link
     * written. It goes to the phone they accepted with.
     */
    public function receiptWhatsappUrl(): string
    {
        $message = Text::translate('Hi :name, here is the receipt for ":title": :url', [
            'name' => $this->accepted_name ?? $this->client_name,
            'title' => $this->title,
            'url' => $this->receiptUrl(),
        ]);

        return 'https://wa.me/'.Phone::international($this->accepted_phone ?? $this->client_phone).'?text='.rawurlencode($message);
    }

    /**
     * The link the client opens.
     */
    public function publicUrl(): string
    {
        return route('public-quote.show', ['publicQuote' => $this->token]);
    }
}

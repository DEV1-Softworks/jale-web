<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentFailure;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\PaymentPhase;
use App\Enums\PaymentStatus;
use App\Support\QrImage;
use Carbon\CarbonInterface;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One charge asked from Pey for a quote, with the quote's worker's own key.
 *
 * The row is written before anything is sent, under the unique key
 * (quote_id, kind, attempt), and the request to Pey is made once: it is never
 * sent again, whatever happens to it.
 */
final class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory, HasUlids;

    /**
     * How long a notification or a QR code can be paid: Pey's minimum.
     */
    public const EXPIRATION_SECONDS = 360;

    /**
     * How long the page offers a payment link. Pey itself never expires
     * one, so a link can still be paid after this.
     */
    public const LINK_WINDOW_SECONDS = 1800;

    /**
     * A request to Pey that has not answered after this long is taken for
     * lost: its outcome is unknown.
     */
    public const SENDING_GRACE_SECONDS = 120;

    /**
     * How long before its time ends a charge starts being checked with Pey,
     * in case the webhook that says it was paid never arrives.
     */
    public const RECONCILE_LEAD_SECONDS = 180;

    /**
     * How long after its time ended a charge is still taken for payable: a
     * payment approved in the last second needs a moment to show at Pey.
     */
    public const SETTLE_GRACE_SECONDS = 60;

    /**
     * Charges of one kind that can be asked for one quote. Anyone with the
     * link can ask, and each notification lands on the client's phone.
     */
    public const MAX_ATTEMPTS = 10;

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => PaymentKind::class,
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'failure' => PaymentFailure::class,
            'attempt' => 'integer',
            'amount_centavos' => 'integer',
            'paid_centavos' => 'integer',
            'outcome_unknown' => 'boolean',
            'send_started_at' => 'datetime',
            'sent_at' => 'datetime',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'notified_at' => 'datetime',
            'seen_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Quote, $this>
     */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    /**
     * Pey confirmed money on this charge: paid, or paid with another amount.
     */
    public function isSettled(): bool
    {
        return $this->status === PaymentStatus::Paid || $this->status === PaymentStatus::AmountMismatch;
    }

    /**
     * What Pey calls this charge: the transaction of a notification, the id
     * of a QR code or of a link. Null while Pey has not answered.
     */
    public function peyId(): ?string
    {
        return match ($this->method) {
            PaymentMethod::Push => $this->pey_transaction_id,
            PaymentMethod::Qr => $this->pey_qr_id,
            PaymentMethod::Link => $this->pey_payment_link_id,
        };
    }

    /**
     * The last moment the client could pay it from what Jale showed them.
     *
     * A charge Pey never answered may still have reached it, at any moment
     * while the request was given for alive, and a notification then lives
     * its whole time on the client's phone.
     */
    public function payableUntil(): CarbonInterface
    {
        if ($this->sent_at !== null) {
            return $this->expires_at;
        }

        return ($this->send_started_at ?? $this->created_at ?? $this->expires_at)
            ->copy()
            ->addSeconds(self::SENDING_GRACE_SECONDS + self::EXPIRATION_SECONDS);
    }

    /**
     * Its time passed long enough ago that a payment made in time would
     * already show at Pey.
     */
    public function isOverdue(): bool
    {
        return $this->payableUntil()->copy()->addSeconds(self::SETTLE_GRACE_SECONDS)->isPast();
    }

    /**
     * The key the Pey SDK locks this charge with, as a second guard against
     * sending it twice. One per row, so it is never used for another charge.
     */
    public function idempotencyKey(): string
    {
        return 'jale-payment-'.$this->ulid;
    }

    /**
     * How long the client has to pay, counted from Pey's answer.
     */
    public function windowSeconds(): int
    {
        return $this->method === PaymentMethod::Link ? self::LINK_WINDOW_SECONDS : self::EXPIRATION_SECONDS;
    }

    /**
     * What to tell a person about this charge right now.
     */
    public function phase(): PaymentPhase
    {
        return match ($this->status) {
            PaymentStatus::Paid => PaymentPhase::Paid,
            PaymentStatus::Expired => PaymentPhase::Expired,
            PaymentStatus::Failed => PaymentPhase::Failed,
            PaymentStatus::AmountMismatch => PaymentPhase::AmountMismatch,
            PaymentStatus::Pending => $this->pendingPhase(),
        };
    }

    /**
     * Seconds until the charge can no longer be paid on the page.
     */
    public function secondsLeft(): int
    {
        return max(0, (int) ceil(now()->diffInSeconds($this->expires_at, absolute: false)));
    }

    /**
     * The time left as minutes and seconds, such as "5:59": what the page
     * shows before its countdown starts.
     */
    public function timeLeft(): string
    {
        $seconds = $this->secondsLeft();

        return intdiv($seconds, 60).':'.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT);
    }

    /**
     * The address of Pey's payment page, for a charge by link. Only an
     * https address is ever put in a page.
     */
    public function linkUrl(): ?string
    {
        return $this->link_url !== null && str_starts_with($this->link_url, 'https://') ? $this->link_url : null;
    }

    /**
     * The QR code as an image address, for a charge that has one.
     */
    public function qrImage(): ?string
    {
        return $this->qr_string === null ? null : QrImage::dataUri($this->qr_string);
    }

    private function pendingPhase(): PaymentPhase
    {
        if ($this->outcome_unknown) {
            return PaymentPhase::Unknown;
        }

        if ($this->sent_at === null) {
            // The process that was sending it may have died: after a while,
            // nobody knows whether Pey received it.
            $startedAt = $this->send_started_at ?? $this->created_at;

            return $startedAt !== null && $startedAt->diffInSeconds(now(), absolute: false) < self::SENDING_GRACE_SECONDS
                ? PaymentPhase::Sending
                : PaymentPhase::Unknown;
        }

        return $this->expires_at->isPast() ? PaymentPhase::Lapsed : PaymentPhase::Waiting;
    }
}

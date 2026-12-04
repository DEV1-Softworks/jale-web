<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\PaymentPhase;
use App\Models\Payment;
use App\Models\Quote;

/**
 * What the payment section of a quote's public page shows: what can be paid
 * now and the charges already asked for it.
 */
final readonly class PaymentPanel
{
    /**
     * @param  ?PaymentKind  $kind  what the quote is waiting for, if anything
     * @param  ?Payment  $unsettled  a charge whose request to Pey has no answer yet, or never got one
     * @param  list<Payment>  $waiting  charges the client can pay now, newest first
     * @param  ?Payment  $last  the latest charge asked, whatever became of it
     * @param  bool  $needsWorker  Pey reported money on a charge and the quote did not advance
     * @param  list<PaymentMethod>  $offered  the methods the client can still ask for
     */
    private function __construct(
        public ?PaymentKind $kind,
        public int $amountCentavos,
        public ?Payment $unsettled,
        public array $waiting,
        public ?Payment $last,
        public bool $needsWorker,
        public array $offered,
        public PaymentMethod $suggested,
    ) {}

    public static function for(Quote $quote, ?string $userAgent = null): self
    {
        $kind = $quote->payableKind();
        $suggested = PaymentMethod::suggestedFor($userAgent);

        if ($kind === null) {
            return new self(null, 0, null, [], null, false, [], $suggested);
        }

        $unsettled = null;
        $waiting = [];
        $last = null;
        $needsWorker = false;

        foreach ($quote->payments as $payment) {
            if ($payment->kind !== $kind) {
                continue;
            }

            $last = $payment;
            $phase = $payment->phase();

            if ($phase === PaymentPhase::Sending || $phase === PaymentPhase::Unknown) {
                $unsettled ??= $payment;
            } elseif ($phase === PaymentPhase::Waiting) {
                array_unshift($waiting, $payment);
            } elseif ($phase === PaymentPhase::Paid || $phase === PaymentPhase::AmountMismatch) {
                $needsWorker = true;
            }
        }

        $taken = array_map(static fn (Payment $payment): PaymentMethod => $payment->method, $waiting);

        $offered = array_values(array_filter(
            PaymentMethod::cases(),
            static fn (PaymentMethod $method): bool => ! in_array($method, $taken, true),
        ));

        return new self($kind, $quote->amountFor($kind), $unsettled, $waiting, $last, $needsWorker, $offered, $suggested);
    }

    /**
     * Something can change without the client doing anything on the page:
     * it is worth asking the server again every few seconds.
     */
    public function isOpen(): bool
    {
        return ! $this->needsWorker && ($this->unsettled !== null || $this->waiting !== []);
    }

    /**
     * The client may ask for a charge.
     */
    public function canAsk(): bool
    {
        return $this->kind !== null && ! $this->needsWorker && $this->unsettled === null && $this->offered !== [];
    }

    /**
     * The method chosen when the form opens: the suggested one, if it is
     * still offered.
     */
    public function preselected(): ?PaymentMethod
    {
        return in_array($this->suggested, $this->offered, true) ? $this->suggested : ($this->offered[0] ?? null);
    }
}

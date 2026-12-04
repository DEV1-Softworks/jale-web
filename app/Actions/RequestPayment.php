<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\PaymentMethod;
use App\Enums\PaymentPhase;
use App\Enums\PaymentStatus;
use App\Enums\QuoteEventType;
use App\Exceptions\PaymentException;
use App\Models\Payment;
use App\Models\Quote;
use Illuminate\Support\Facades\DB;

/**
 * The client asks to pay what the quote is waiting for: the deposit, or the
 * balance once the worker asked for it.
 */
final class RequestPayment
{
    public function __construct(private readonly SendPaymentToPey $sendPaymentToPey) {}

    /**
     * Returns the charge the client should see. A repeated request (a double
     * tap, a reload, a second tab) gets the charge that already exists and
     * sends nothing: only the request that wrote the row sends it, once.
     *
     * The client may ask again with another method while a charge waits, so
     * a notification that never arrived can become a QR code. Each method
     * has at most one charge waiting. While a request to Pey has no answer,
     * nothing new is asked: that charge may exist.
     *
     * @throws PaymentException when there is nothing to pay or the worker cannot charge
     */
    public function handle(Quote $quote, PaymentMethod $method): Payment
    {
        [$payment, $isNew] = DB::transaction(function () use ($quote, $method): array {
            $locked = Quote::query()->whereKey($quote->id)->lockForUpdate()->firstOrFail();
            $worker = $locked->worker()->firstOrFail();

            $kind = $locked->payableKind() ?? throw PaymentException::nothingToPay();
            $amount = $locked->amountFor($kind);

            $earlier = $locked->payments()->where('kind', $kind)->get();
            $attempt = 1;

            foreach ($earlier as $payment) {
                $attempt = max($attempt, $payment->attempt + 1);
                $phase = $payment->phase();

                // Money may have moved: a person decides what happens next.
                if ($phase === PaymentPhase::Paid || $phase === PaymentPhase::AmountMismatch) {
                    throw PaymentException::needsTheWorker($worker->name);
                }

                if ($phase === PaymentPhase::Sending || $phase === PaymentPhase::Unknown) {
                    return [$payment, false];
                }
            }

            $waiting = $earlier->first(
                static fn (Payment $payment): bool => $payment->method === $method && $payment->phase() === PaymentPhase::Waiting,
            );

            if ($waiting !== null) {
                return [$waiting, false];
            }

            if (! $worker->canCharge()) {
                throw PaymentException::workerCannotCharge($worker->name);
            }

            if ($earlier->count() >= Payment::MAX_ATTEMPTS) {
                throw PaymentException::tooManyAttempts($worker->name);
            }

            $payment = new Payment;
            $payment->quote_id = $locked->id;
            $payment->kind = $kind;
            $payment->attempt = $attempt;
            $payment->method = $method;
            $payment->amount_centavos = $amount;
            $payment->status = PaymentStatus::Pending;
            // Until Pey answers. The time to pay counts from its answer.
            $payment->expires_at = now()->addSeconds($payment->windowSeconds());
            $payment->save();

            $locked->record(QuoteEventType::PaymentRequested, [
                'payment' => $payment->ulid,
                'kind' => $kind->value,
                'method' => $method->value,
            ]);

            return [$payment, true];
        });

        // Outside the transaction: the row exists before the request leaves,
        // and no lock is held while Pey answers.
        return $isNew ? $this->sendPaymentToPey->handle($payment) : $payment;
    }
}

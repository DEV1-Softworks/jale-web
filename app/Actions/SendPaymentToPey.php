<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\PaymentFailure;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PeyConnectionStatus;
use App\Enums\QuoteEventType;
use App\Models\Payment;
use App\Models\Quote;
use App\Models\User;
use Dev1\Pey\Dto\Request\CreatePaymentLinkRequest;
use Dev1\Pey\Dto\Request\CreatePushNotificationRequest;
use Dev1\Pey\Dto\Request\CreateQrRequest;
use Dev1\Pey\Exception\AuthenticationException;
use Dev1\Pey\Exception\BankAccountNotAllowedException;
use Dev1\Pey\Exception\ConfigurationException;
use Dev1\Pey\Exception\ForbiddenException;
use Dev1\Pey\Exception\PeyException;
use Dev1\Pey\Exception\ValidationException;
use Dev1\Pey\Laravel\Facades\Pey;
use Dev1\Pey\Money\Amount;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends one charge to Pey, with the quote's worker's own key, once.
 *
 * Pey has no idempotency keys and no sandbox: a second POST is a second
 * charge. So this never sends a charge again, and never asks Pey twice:
 *
 * 1. it claims the row first, so only one process ever sends it;
 * 2. it sends through the SDK's IdempotentRequests, keyed by the row;
 * 3. a failure that leaves the outcome in doubt keeps the charge pending
 *    and marked, and nothing new is asked until it is reconciled.
 */
final class SendPaymentToPey
{
    /** What a bank's app shows of a concept. */
    private const CONCEPT_LENGTH = 40;

    public function handle(Payment $payment): Payment
    {
        $claimed = Payment::query()
            ->whereKey($payment->id)
            ->where('status', PaymentStatus::Pending)
            ->whereNull('send_started_at')
            ->whereNull('sent_at')
            ->update(['send_started_at' => now()]);

        if ($claimed !== 1) {
            return $payment->refresh();
        }

        $payment->refresh();

        $quote = $payment->quote()->firstOrFail();
        $worker = $quote->worker()->firstOrFail();

        try {
            $answer = $this->send($payment, $quote, $worker);
        } catch (AuthenticationException|ForbiddenException $e) {
            // Pey answered that the key is not valid: nothing was created.
            $this->markKeyRejected($worker);

            return $this->fail($payment, $quote, PaymentFailure::KeyRejected, $e);
        } catch (ValidationException|ConfigurationException|BankAccountNotAllowedException $e) {
            // Stopped before leaving, or refused by Pey as not valid (400):
            // nothing was created.
            return $this->fail($payment, $quote, PaymentFailure::Refused, $e);
        } catch (Throwable $e) {
            // Anything else may have reached Pey. The SDK decides which
            // failures are safe; the app only trusts the ones above.
            return $this->leaveUnconfirmed($payment, $quote, $e);
        }

        $payment->forceFill($answer);
        $payment->sent_at = now();
        $payment->expires_at = now()->addSeconds($payment->windowSeconds());
        $payment->save();

        return $payment;
    }

    /**
     * The one request to Pey. The amount comes from the row, in centavos.
     * No bank account is named: the charge goes to the account of the key.
     *
     * @return array<string, string>
     *
     * @throws PeyException
     */
    private function send(Payment $payment, Quote $quote, User $worker): array
    {
        $requests = Pey::idempotentFor($worker->ulid);
        $key = $payment->idempotencyKey();
        $amount = Amount::fromCentavos($payment->amount_centavos);
        $concept = Str::limit(Str::ascii($payment->kind->label().': '.$quote->title), self::CONCEPT_LENGTH, '');
        $metadata = ['jale_payment' => $payment->ulid];

        if ($payment->method === PaymentMethod::Push) {
            $push = $requests->createPushNotification($key, new CreatePushNotificationRequest(
                amount: $amount,
                phoneNumber: (string) $quote->accepted_phone,
                concept: $concept,
                expiration: Payment::EXPIRATION_SECONDS,
                metadata: $metadata,
            ));

            return ['pey_transaction_id' => $push->transactionId, 'pey_codi_id' => $push->codiId];
        }

        if ($payment->method === PaymentMethod::Qr) {
            $qr = $requests->createQr($key, new CreateQrRequest(
                amount: $amount,
                concept: $concept,
                expiration: Payment::EXPIRATION_SECONDS,
                metadata: $metadata,
            ));

            return ['pey_qr_id' => $qr->id, 'qr_string' => $qr->qrString];
        }

        // Pey sends the client back to the quote. It only takes https.
        $back = Str::replaceStart('http://', 'https://', $quote->publicUrl());

        $link = $requests->createPaymentLink(new CreatePaymentLinkRequest(
            amount: $amount,
            successUrl: $back,
            backUrl: $back,
            clientReferenceId: $key,
            metadata: $metadata,
        ));

        return ['pey_payment_link_id' => $link->id, 'link_url' => $link->url];
    }

    private function fail(Payment $payment, Quote $quote, PaymentFailure $failure, PeyException $e): Payment
    {
        $payment->status = PaymentStatus::Failed;
        $payment->failure = $failure;
        $payment->save();

        $quote->record(QuoteEventType::PaymentFailed, [
            'payment' => $payment->ulid,
            'kind' => $payment->kind->value,
            'method' => $payment->method->value,
            'reason' => $failure->value,
        ]);

        Log::notice('A charge was not created: Pey did not take the request.', $this->context($payment, $e));

        return $payment;
    }

    private function leaveUnconfirmed(Payment $payment, Quote $quote, Throwable $e): Payment
    {
        $payment->outcome_unknown = true;
        $payment->save();

        $quote->record(QuoteEventType::PaymentUnconfirmed, [
            'payment' => $payment->ulid,
            'kind' => $payment->kind->value,
            'method' => $payment->method->value,
        ]);

        Log::warning('A charge was sent to Pey and its outcome is unknown. It stays pending until it is reconciled.', $this->context($payment, $e));

        if (! $e instanceof PeyException) {
            report($e);
        }

        return $payment;
    }

    private function markKeyRejected(User $worker): void
    {
        $connection = $worker->peyConnection;

        if ($connection !== null) {
            $connection->status = PeyConnectionStatus::Rejected;
            $connection->save();
        }
    }

    /**
     * For the log: who and what kind of failure. Never the SDK's message,
     * which can repeat what Pey answered, and never a phone.
     *
     * @return array<string, int|string|null>
     */
    private function context(Payment $payment, Throwable $e): array
    {
        return [
            'payment' => $payment->ulid,
            'method' => $payment->method->value,
            'exception' => $e::class,
            'http_status' => $e instanceof PeyException ? $e->httpStatus() : null,
            'pey_error' => $e instanceof PeyException ? $e->errorType() : null,
        ];
    }
}

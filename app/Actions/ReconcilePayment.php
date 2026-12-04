<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\PaymentMethod;
use App\Enums\PaymentPhase;
use App\Enums\PaymentStatus;
use App\Enums\QuoteEventType;
use App\Exceptions\PeyUnavailableException;
use App\Models\Payment;
use App\Models\Quote;
use App\Pey\WorkerPey;
use Dev1\Pey\Dto\Response\Transaction;
use Dev1\Pey\Dto\Response\TransactionSummary;
use Dev1\Pey\Enum\PayableType;
use Dev1\Pey\Exception\AuthenticationException;
use Dev1\Pey\Exception\ForbiddenException;
use Dev1\Pey\Exception\NotFoundException;
use Dev1\Pey\Exception\PeyException;
use Dev1\Pey\PeyClientInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Asks Pey what became of a charge that is still pending, without waiting
 * for a webhook, and closes it when its time has passed.
 *
 * It only reads from Pey, with the key of the charge's own worker: it never
 * creates, repeats or cancels anything there. What it finds paid goes
 * through ConfirmPayment, which asks Pey again and makes the change once. A
 * charge becomes `expired` only after Pey answered that nobody paid it.
 *
 * A charge Pey never answered has no id to ask about. It is looked for among
 * the worker's latest transactions by the reference it was sent with.
 */
final class ReconcilePayment
{
    /**
     * How many of the worker's latest transactions are read to find a
     * charge that Pey never answered.
     */
    private const SEARCH_LIMIT = 400;

    /**
     * How far Pey's clock and this one may be apart.
     */
    private const CLOCK_MARGIN_SECONDS = 300;

    public function __construct(
        private readonly ConfirmPayment $confirmPayment,
        private readonly WorkerPey $workerPey,
    ) {}

    /**
     * Safe to run any number of times, and at the same time.
     *
     * @throws PeyUnavailableException when Pey cannot be asked; nothing changes and the next run asks again
     */
    public function handle(int $paymentId): void
    {
        $payment = Payment::query()->find($paymentId);

        // A request to Pey that may still be answered is left alone.
        if ($payment === null || $payment->status !== PaymentStatus::Pending || $payment->phase() === PaymentPhase::Sending) {
            return;
        }

        $worker = $payment->quote()->firstOrFail()->worker()->firstOrFail();

        // GETs only: asking again is always safe.
        try {
            $paid = $this->paidTransactions($this->workerPey->client($worker->ulid), $payment);
        } catch (AuthenticationException|ForbiddenException $e) {
            // Pey no longer takes the key: asking again would only fail again.
            $worker->peyConnection?->markRejected();

            throw PeyUnavailableException::from($e);
        } catch (PeyException $e) {
            throw PeyUnavailableException::from($e);
        }

        $payableId = $payment->peyId();

        if ($payableId !== null) {
            foreach ($paid as $transactionId) {
                $this->confirmPayment->handle($worker->ulid, $payment->method, $payableId, $transactionId);
            }
        }

        // Pey has answered, and nothing it said settled the charge.
        $this->expireIfOverdue($payment);
    }

    /**
     * The transactions Pey reports as paid for this charge.
     *
     * @return list<string>
     *
     * @throws PeyException
     */
    private function paidTransactions(PeyClientInterface $pey, Payment $payment): array
    {
        $id = $payment->peyId();

        if ($id === null) {
            $found = $this->findByReference($pey, $payment);

            return $found !== null && $this->adopt($payment, $found) && $found->isPaid() ? [$found->id] : [];
        }

        try {
            return match ($payment->method) {
                PaymentMethod::Push => $pey->transactions()->get($id)->isPaid() ? [$id] : [],
                PaymentMethod::Qr => $this->paidWithQr($pey, $id),
                PaymentMethod::Link => array_map(
                    static fn (TransactionSummary $transaction): string => $transaction->transactionId,
                    $pey->paymentLinks()->get($id)->transactions,
                ),
            };
        } catch (NotFoundException) {
            // Pey knows nothing by that id for this key, so nothing was paid
            // that this key could confirm.
            Log::warning('Pey does not know a charge it had answered for. It is taken for unpaid.', [
                'payment' => $payment->ulid,
                'method' => $payment->method->value,
            ]);

            return [];
        }
    }

    /**
     * A QR code can be scanned more than once: every payment counts.
     *
     * @return list<string>
     *
     * @throws PeyException
     */
    private function paidWithQr(PeyClientInterface $pey, string $qrId): array
    {
        $paid = [];

        foreach ($pey->transactions()->allForCodiQr($qrId) as $transaction) {
            if ($transaction->isPaid()) {
                $paid[] = $transaction->id;
            }
        }

        return $paid;
    }

    /**
     * Looks for a charge that Pey never answered, among the worker's own
     * transactions, newest first, back to when the charge was sent: nothing
     * older can be it. Every charge is sent with its reference as
     * `jale_payment`.
     *
     * @throws PeyException
     */
    private function findByReference(PeyClientInterface $pey, Payment $payment): ?Transaction
    {
        $since = ($payment->send_started_at ?? $payment->created_at)?->getTimestamp() ?? 0;
        $read = 0;

        foreach ($pey->transactions()->allForApiKey() as $transaction) {
            if ($transaction->dateCreated->getTimestamp() < $since - self::CLOCK_MARGIN_SECONDS) {
                return null;
            }

            if (($transaction->metadata->externalMetadata['jale_payment'] ?? null) === $payment->ulid) {
                return $transaction;
            }

            if (++$read >= self::SEARCH_LIMIT) {
                Log::warning('A charge Pey never answered for was not among the latest transactions of its worker. The search stopped.', [
                    'payment' => $payment->ulid,
                    'read' => $read,
                ]);

                return null;
            }
        }

        return null;
    }

    /**
     * Writes on the charge the id Pey gave it, now that it is known, so that
     * a webhook and ConfirmPayment can find it.
     */
    private function adopt(Payment $payment, Transaction $transaction): bool
    {
        [$column, $type, $id] = match ($payment->method) {
            PaymentMethod::Push => ['pey_transaction_id', PayableType::CodiPushNotification, $transaction->id],
            PaymentMethod::Qr => ['pey_qr_id', PayableType::CodiQr, $transaction->payableId],
            PaymentMethod::Link => ['pey_payment_link_id', PayableType::PaymentLink, $transaction->payableId],
        };

        $context = ['payment' => $payment->ulid, 'method' => $payment->method->value, 'transaction' => $transaction->id];

        if ($transaction->payableType !== $type || $id === null || $id === '') {
            Log::warning('A transaction carries the reference of a charge of another kind. Nothing was changed.', $context);

            return false;
        }

        if (Payment::query()->where($column, $id)->whereKeyNot($payment->id)->exists()) {
            Log::warning('A transaction carries the reference of a charge and the id of another. Nothing was changed.', $context);

            return false;
        }

        Payment::query()
            ->whereKey($payment->id)
            ->where('status', PaymentStatus::Pending)
            ->whereNull($column)
            ->update([$column => $id]);

        $payment->refresh();

        if ($payment->peyId() !== $id) {
            return false;
        }

        Log::info('A charge Pey never answered for was found at Pey.', $context);

        return true;
    }

    /**
     * The one change this makes, under a lock on the quote and on the
     * charge, in the order ConfirmPayment takes them. A payment that Pey
     * reports later still settles an expired charge.
     */
    private function expireIfOverdue(Payment $payment): void
    {
        DB::transaction(function () use ($payment): void {
            $quote = Quote::query()->whereKey($payment->quote_id)->lockForUpdate()->firstOrFail();
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== PaymentStatus::Pending || ! $locked->isOverdue()) {
                return;
            }

            $locked->status = PaymentStatus::Expired;
            $locked->outcome_unknown = false;
            $locked->save();

            $quote->record(QuoteEventType::PaymentExpired, [
                'payment' => $locked->ulid,
                'kind' => $locked->kind->value,
                'method' => $locked->method->value,
            ]);
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\QuoteEventType;
use App\Enums\QuoteStatus;
use App\Events\PaymentSettled;
use App\Exceptions\PeyUnavailableException;
use App\Models\Payment;
use App\Models\Quote;
use App\Models\User;
use App\Pey\WorkerPey;
use Dev1\Pey\Dto\Response\Transaction;
use Dev1\Pey\Enum\PayableType;
use Dev1\Pey\Exception\PeyException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Confirms with Pey that a charge was paid, and only then marks it.
 *
 * A webhook is a notification, not proof: nothing it says is used except
 * which transaction to ask about. The transaction is read from Pey with the
 * worker's own key, and the charge is marked paid only when Pey says PAID,
 * the transaction is for that very charge, and the base amount (without tip
 * or fee) is the charge's amount to the centavo.
 */
final class ConfirmPayment
{
    public function __construct(
        private readonly WorkerPey $workerPey,
    ) {}

    /**
     * Safe to run any number of times, and at the same time: the change
     * happens once, under a lock, and a Pey transaction settles one charge.
     *
     * @param  string  $workerUlid  the worker whose address Pey called
     * @param  string  $payableId  what Pey says was paid: the transaction of a notification, the id of a QR code or of a link
     * @param  string  $transactionId  the transaction to confirm
     *
     * @throws PeyUnavailableException when Pey cannot be asked; nothing changes and the caller may try again
     */
    public function handle(string $workerUlid, PaymentMethod $method, string $payableId, string $transactionId): ?Payment
    {
        $context = ['worker' => $workerUlid, 'method' => $method->value, 'transaction' => $transactionId];
        $worker = User::query()->where('ulid', $workerUlid)->first();

        // Only among this worker's quotes: one worker's webhook can never
        // touch another's charge.
        $payment = $worker === null ? null : Payment::query()
            ->where('method', $method)
            ->where(self::idColumn($method), $payableId)
            ->whereHas('quote', static fn ($quote) => $quote->where('user_id', $worker->id))
            ->first();

        if ($worker === null || $payment === null) {
            Log::notice('Pey reported a payment that matches no charge of this worker. Nothing was changed.', $context);

            return null;
        }

        $context['payment'] = $payment->ulid;

        // A GET: asking again is always safe.
        try {
            $transaction = $this->workerPey->client($worker->ulid)->transactions()->get($transactionId);
        } catch (PeyException $e) {
            throw PeyUnavailableException::from($e);
        }

        if (! $transaction->isPaid()) {
            Log::notice('Pey does not report this transaction as paid. Nothing was changed.', $context + ['status' => $transaction->status->value]);

            return null;
        }

        if (! self::isFor($transaction, $payment, $method, $payableId, $transactionId)) {
            Log::warning('A paid transaction is not for the charge it was reported for. Nothing was changed.', $context);

            return null;
        }

        [$settled, $changed] = $this->settle($payment, $transaction);

        if ($changed) {
            PaymentSettled::dispatch($settled->id);
        }

        return $settled;
    }

    /**
     * The one transition, under a lock on the quote and on the charge.
     *
     * @return array{Payment, bool} the charge, and whether this call changed it
     */
    private function settle(Payment $payment, Transaction $transaction): array
    {
        return DB::transaction(function () use ($payment, $transaction): array {
            $quote = Quote::query()->whereKey($payment->quote_id)->lockForUpdate()->firstOrFail();
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            $meta = ['payment' => $locked->ulid, 'kind' => $locked->kind->value, 'method' => $locked->method->value];

            if ($locked->isSettled()) {
                // Already settled. Another transaction on the same charge is
                // money nobody asked for: the worker is told, once.
                if ($locked->pey_transaction_id !== $transaction->id && ! $this->alreadyNoted($quote, $transaction->id)) {
                    $quote->record(QuoteEventType::PaymentUnexpected, $meta + ['transaction' => $transaction->id]);
                    Log::warning('A second transaction was paid on a charge that was already settled.', ['payment' => $locked->ulid, 'transaction' => $transaction->id]);
                }

                return [$locked, false];
            }

            // A transaction settles one charge. The unique index says so too.
            if (Payment::query()->where('pey_transaction_id', $transaction->id)->whereKeyNot($locked->id)->exists()) {
                return [$locked, false];
            }

            // Tip and fee are not part of what was owed: only the base counts.
            $base = $transaction->amountBreakdown?->base->centavos();

            $locked->pey_transaction_id = $transaction->id;
            $locked->paid_centavos = $base;
            $locked->outcome_unknown = false;
            $locked->failure = null;

            if ($base !== $locked->amount_centavos) {
                $locked->status = PaymentStatus::AmountMismatch;
                $locked->save();
                $quote->record(QuoteEventType::PaymentAmountMismatch, $meta);

                return [$locked, true];
            }

            $locked->status = PaymentStatus::Paid;
            // The moment Pey says, in the application's time zone (UTC).
            $locked->paid_at = $transaction->datePaid === null ? now() : now()->setTimestamp($transaction->datePaid->getTimestamp());
            $locked->save();

            $quote->record($this->advance($quote, $locked->kind) ? QuoteEventType::PaymentPaid : QuoteEventType::PaymentUnexpected, $meta);

            return [$locked, true];
        });
    }

    /**
     * Moves the quote on, if it was waiting for this part. A payment on a
     * quote that was not (already paid by another charge, cancelled) is kept
     * as paid and the quote stays where it is.
     */
    private function advance(Quote $quote, PaymentKind $kind): bool
    {
        if ($quote->payableKind() !== $kind) {
            return false;
        }

        $quote->status = $kind === PaymentKind::Deposit && $quote->balance_centavos > 0
            ? QuoteStatus::DepositPaid
            : QuoteStatus::Paid;
        $quote->save();

        return true;
    }

    private function alreadyNoted(Quote $quote, string $transactionId): bool
    {
        return $quote->events()
            ->where('type', QuoteEventType::PaymentUnexpected)
            ->where('meta->transaction', $transactionId)
            ->exists();
    }

    /**
     * The transaction Pey returned is the one asked for, and it paid this
     * charge and no other.
     */
    private static function isFor(Transaction $transaction, Payment $payment, PaymentMethod $method, string $payableId, string $transactionId): bool
    {
        if ($transaction->id !== $transactionId || $transaction->payableType !== self::payableType($method)) {
            return false;
        }

        // A notification is its own transaction. A QR code and a link are
        // paid by a transaction that names them.
        return $method === PaymentMethod::Push
            ? $transaction->id === $payment->pey_transaction_id
            : $transaction->payableId === $payableId;
    }

    private static function payableType(PaymentMethod $method): PayableType
    {
        return match ($method) {
            PaymentMethod::Push => PayableType::CodiPushNotification,
            PaymentMethod::Qr => PayableType::CodiQr,
            PaymentMethod::Link => PayableType::PaymentLink,
        };
    }

    private static function idColumn(PaymentMethod $method): string
    {
        return match ($method) {
            PaymentMethod::Push => 'pey_transaction_id',
            PaymentMethod::Qr => 'pey_qr_id',
            PaymentMethod::Link => 'pey_payment_link_id',
        };
    }
}

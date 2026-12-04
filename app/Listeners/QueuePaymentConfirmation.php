<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\PaymentMethod;
use App\Jobs\ConfirmPeyTransaction;
use Dev1\Pey\Laravel\Events\CodiPushNotificationPaymentReceived;
use Dev1\Pey\Laravel\Events\CodiQrPaymentReceived;
use Dev1\Pey\Laravel\Events\PaymentLinkStatusUpdated;

/**
 * A verified webhook said a charge was paid. That is a notification, not
 * proof: this only queues the question to Pey, with identifiers taken from
 * the webhook and nothing else of it.
 *
 * It runs inside the webhook request so that the queued job never holds the
 * webhook's payload. If the job cannot be queued the webhook is answered
 * with an error and Pey delivers it again.
 */
final class QueuePaymentConfirmation
{
    public function handle(CodiPushNotificationPaymentReceived|CodiQrPaymentReceived|PaymentLinkStatusUpdated $received): void
    {
        // Only the per-worker address is registered. Without a worker there
        // is no key to confirm with.
        if ($received->tenant === null) {
            return;
        }

        if ($received instanceof CodiPushNotificationPaymentReceived) {
            ConfirmPeyTransaction::dispatch($received->tenant, PaymentMethod::Push, $received->event->transactionId, $received->event->transactionId);

            return;
        }

        if ($received instanceof CodiQrPaymentReceived) {
            ConfirmPeyTransaction::dispatch($received->tenant, PaymentMethod::Qr, $received->event->codiQrId, $received->event->transactionId);

            return;
        }

        // A link reports every transaction settled against it, whatever its
        // own status says. Each one is confirmed on its own.
        foreach ($received->event->transactions as $transaction) {
            ConfirmPeyTransaction::dispatch($received->tenant, PaymentMethod::Link, $received->event->paymentLinkId, $transaction->transactionId);
        }
    }
}

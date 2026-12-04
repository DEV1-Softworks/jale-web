<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PeyMode;
use App\Models\Payment;
use App\Pey\Fake\FakePeyAccounts;
use Dev1\Pey\Testing\FakePeyClient;
use Dev1\Pey\Testing\SimulatedPayment;
use Dev1\Pey\Testing\WebhookSigner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use LogicException;

/**
 * Fake mode only. Plays the client paying a charge in their bank's app:
 * the worker's made-up Pey account marks it paid, and the webhook Pey would
 * send is signed with the SDK's signer and that worker's secret, and posted
 * to the worker's own address.
 *
 * From there on nothing is simulated: the app verifies the signature, asks
 * the (made-up) Pey for the transaction and makes the one transition.
 */
#[Signature('jale:simulate-payment
    {payment? : The reference of the charge. The latest pending one by default}
    {--twice : Deliver the webhook twice, as Pey can}
    {--url= : Where to post the webhook. The address of the charge\'s worker by default}')]
#[Description('Fake mode: pay a charge as the client would, and deliver Pey\'s signed webhook')]
final class SimulatePayment extends Command
{
    public function handle(FakePeyAccounts $accounts): int
    {
        if (! PeyMode::current()->isFake()) {
            $this->error('jale:simulate-payment only runs with PEY_MODE=fake. With the real Pey, the client pays in their bank\'s app.');

            return self::FAILURE;
        }

        $payment = $this->payment();

        if ($payment === null) {
            $this->error('There is no such charge, or no pending charge that Pey answered for. Ask for one from the quote\'s page first.');

            return self::FAILURE;
        }

        $id = $payment->peyId();
        $worker = $payment->quote()->firstOrFail()->worker()->firstOrFail();
        $connection = $worker->peyConnection;

        if ($id === null || $connection === null) {
            $this->error('This charge cannot be paid: Pey never answered for it, or its worker has no Pey account.');

            return self::FAILURE;
        }

        try {
            $paid = $accounts->using($worker->ulid, static fn (FakePeyClient $pey): SimulatedPayment => match ($payment->method) {
                PaymentMethod::Push => $pey->simulatePushNotificationPayment($id),
                PaymentMethod::Qr => $pey->simulateQrPayment($id),
                PaymentMethod::Link => $pey->simulatePaymentLinkPayment($id),
            });
        } catch (LogicException $e) {
            // Paid already, for example. The fake says which.
            $this->error('The made-up Pey did not take the payment: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Paid at the made-up Pey: charge {$payment->ulid}, transaction {$paid->transaction->id}.");

        // The secret signs the webhook and goes nowhere else.
        $webhook = WebhookSigner::sign($connection->webhook_secret, $paid->webhookBody, timestamp: now()->getTimestamp());
        $url = $this->option('url');
        $url = is_string($url) && $url !== '' ? $url : $worker->peyWebhookUrl();

        for ($delivery = 1; $delivery <= ($this->option('twice') === true ? 2 : 1); $delivery++) {
            try {
                $response = Http::withHeaders($webhook->headers)
                    ->withBody($webhook->body, 'application/json')
                    ->timeout(15)
                    ->post($url);
            } catch (ConnectionException) {
                $this->error("The webhook could not be delivered to {$url}. Is the app running there? Use --url to post it elsewhere.");

                return self::FAILURE;
            }

            $this->line("Webhook {$webhook->id}, delivery {$delivery}: HTTP {$response->status()} {$response->body()}");

            if (! $response->successful()) {
                return self::FAILURE;
            }
        }

        $status = $payment->refresh()->status;

        $this->line($status === PaymentStatus::Pending
            ? 'The charge is still pending: the queue worker confirms it with Pey in a moment.'
            : 'The charge is now: '.$status->value.'.');

        return self::SUCCESS;
    }

    private function payment(): ?Payment
    {
        $reference = $this->argument('payment');

        if (is_string($reference) && $reference !== '') {
            return Payment::query()->where('ulid', $reference)->first();
        }

        return Payment::query()
            ->where('status', PaymentStatus::Pending)
            ->whereNotNull('sent_at')
            ->latest('id')
            ->first();
    }
}

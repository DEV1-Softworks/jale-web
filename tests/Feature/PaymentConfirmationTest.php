<?php

declare(strict_types=1);

use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\QuoteEventType;
use App\Enums\QuoteStatus;
use App\Events\PaymentSettled;
use App\Jobs\ConfirmPeyTransaction;
use App\Mail\PaymentSettledMail;
use App\Models\Payment;
use App\Models\PeyConnection;
use App\Models\Quote;
use App\Models\User;
use Database\Factories\PeyConnectionFactory;
use Dev1\Pey\Dto\Request\CreatePushNotificationRequest;
use Dev1\Pey\Dto\Request\CreateQrRequest;
use Dev1\Pey\Enum\PaymentMethod as PeyPaymentMethod;
use Dev1\Pey\Exception\ServerException;
use Dev1\Pey\Http\ApiError;
use Dev1\Pey\Laravel\Facades\Pey;
use Dev1\Pey\Laravel\Testing\InteractsWithPey;
use Dev1\Pey\Money\Amount;
use Dev1\Pey\Testing\SimulatedPayment;
use Dev1\Pey\Testing\WebhookSigner;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

// Pey tells a worker's address that a charge was paid. Nothing is believed
// until Pey's API, asked with that worker's key, says the same.

uses(InteractsWithPey::class);

/**
 * Ana, another worker, with her own Pey account, key and webhook secret.
 */
function electrician(): User
{
    $worker = plumber(['name' => 'Ana Ruiz', 'email' => 'ana@example.com', 'phone' => '5587654321', 'slug' => 'ana-electricista']);

    PeyConnection::factory()->for($worker, 'worker')->create([
        'api_key' => PeyConnectionFactory::apiKey('An4a'),
        'key_last4' => 'An4a',
        'webhook_secret' => PeyConnectionFactory::webhookSecret('ana'),
    ]);

    // Each worker's fake numbers its ids from 1, so two workers would be
    // given the same ids, which Pey never does. Ana's account has been used
    // before: her next ids are not Juan's.
    $pey = peyFakeFor($worker);

    foreach (range(1, 20) as $earlier) {
        $pey->codi()->createQr(new CreateQrRequest(amount: Amount::fromCentavos(100), concept: 'Antes', expiration: 360));
    }

    return $worker;
}

/**
 * The client asks for a charge from the quote's page.
 */
function askToPay(Quote $quote, PaymentMethod $method = PaymentMethod::Push): Payment
{
    test()->post("/q/{$quote->token}/pagos", ['method' => $method->value])
        ->assertRedirect("/q/{$quote->token}#pago")
        ->assertSessionMissing('payment-error');

    return Payment::query()->whereBelongsTo($quote)->latest('id')->firstOrFail();
}

/**
 * The client pays the charge in their bank's app. Returns the transaction
 * Pey now reports and the webhook it would send.
 */
function payAtPey(Payment $payment): SimulatedPayment
{
    $pey = peyFakeFor($payment->quote()->firstOrFail()->worker()->firstOrFail());

    return match ($payment->method) {
        PaymentMethod::Push => $pey->simulatePushNotificationPayment((string) $payment->pey_transaction_id),
        PaymentMethod::Qr => $pey->simulateQrPayment((string) $payment->pey_qr_id),
        PaymentMethod::Link => $pey->simulatePaymentLinkPayment((string) $payment->pey_payment_link_id),
    };
}

/**
 * Pey calls the worker's address, with that worker's signature.
 */
function sendWebhook(SimulatedPayment|string $webhook, User $worker, ?string $id = null): TestResponse
{
    return (fn (): TestResponse => $this->postPeyWebhook($webhook, id: $id, tenant: $worker->ulid))->call(test());
}

/**
 * Somebody calls an address with a body signed with $secret.
 */
function sendSigned(string $uri, string $secret, string $body, ?string $sentBody = null, ?int $timestamp = null): TestResponse
{
    $signed = WebhookSigner::sign($secret, $body, null, $timestamp ?? now()->getTimestamp());

    return (fn (): TestResponse => $this->call(
        'POST',
        $uri,
        [],
        [],
        [],
        $this->transformHeadersToServerVars($signed->headers + ['Content-Type' => 'application/json']),
        $sentBody ?? $signed->body,
    ))->call(test());
}

/**
 * How many times Pey was asked about a transaction with this worker's key.
 */
function questionsToPey(User $worker): int
{
    return count(peyFakeFor($worker)->callsTo('transactions.get'));
}

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-12-04 10:00:00', 'America/Mexico_City'));
    Pey::fake();
    Mail::fake();
});

describe('the address Pey calls', function (): void {
    it('answers 404 for a worker that does not exist', function (): void {
        sendSigned('/webhooks/pey/'.Str::lower((string) Str::ulid()), PeyConnectionFactory::webhookSecret(), '{"type":"codi.pn.payment_received"}')
            ->assertNotFound()
            ->assertExactJson(['error' => 'unknown_tenant']);
    });

    it('answers 404 for a worker who has not connected Pey', function (): void {
        sendSigned('/webhooks/pey/'.plumber()->ulid, PeyConnectionFactory::webhookSecret(), '{"type":"codi.pn.payment_received"}')
            ->assertNotFound()
            ->assertExactJson(['error' => 'unknown_tenant']);
    });

    it('answers 400 and changes nothing when the signature is not the worker\'s', function (string $secret): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote);
        electrician();

        sendSigned("/webhooks/pey/{$quote->worker->ulid}", $secret, payAtPey($payment)->webhookBody)
            ->assertStatus(400)
            ->assertExactJson(['error' => 'invalid_webhook']);

        expect($payment->refresh()->status)->toBe(PaymentStatus::Pending)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::Accepted)
            ->and(questionsToPey($quote->worker))->toBe(0);

        Mail::assertNothingSent();
    })->with([
        'a made-up secret' => [PeyConnectionFactory::webhookSecret('nobody')],
        'another worker\'s secret' => [PeyConnectionFactory::webhookSecret('ana')],
    ]);

    it('answers 400 when the body was changed after it was signed', function (): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote);
        $body = payAtPey($payment)->webhookBody;

        sendSigned("/webhooks/pey/{$quote->worker->ulid}", PeyConnectionFactory::webhookSecret(), $body, sentBody: $body.' ')
            ->assertStatus(400);

        expect($payment->refresh()->status)->toBe(PaymentStatus::Pending)
            ->and(questionsToPey($quote->worker))->toBe(0);
    });

    it('answers 400 for a webhook signed an hour ago', function (): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote);

        sendSigned("/webhooks/pey/{$quote->worker->ulid}", PeyConnectionFactory::webhookSecret(), payAtPey($payment)->webhookBody, timestamp: now()->subHour()->getTimestamp())
            ->assertStatus(400);

        expect($payment->refresh()->status)->toBe(PaymentStatus::Pending);
    });

    it('starts no session and sets no cookie', function (): void {
        $quote = acceptedQuote();

        $response = sendWebhook(payAtPey(askToPay($quote)), $quote->worker)->assertOk();

        expect($response->headers->getCookies())->toBe([])
            ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
    });

    it('is the only address that changes something without a CSRF token', function (): void {
        // Laravel's own route for files on the local disk is left out: it
        // only answers a URL signed with the application's key.
        $outsideTheWebGroup = collect(Route::getRoutes()->getRoutes())
            ->reject(static fn (RoutingRoute $route): bool => Str::startsWith((string) $route->getName(), 'storage.'))
            ->filter(static fn (RoutingRoute $route): bool => array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) !== [])
            ->reject(static fn (RoutingRoute $route): bool => in_array('web', $route->gatherMiddleware(), true) && $route->excludedMiddleware() === [])
            ->map(static fn (RoutingRoute $route): string => $route->uri())
            ->values()
            ->all();

        expect($outsideTheWebGroup)->toBe(['webhooks/pey/{tenant}']);
    });

    it('is rate-limited per caller and worker', function (): void {
        $juan = plumberWhoCharges();
        $ana = electrician();

        foreach (range(1, 120) as $attempt) {
            sendSigned("/webhooks/pey/{$juan->ulid}", PeyConnectionFactory::webhookSecret('nobody'), '{}')->assertStatus(400);
        }

        sendSigned("/webhooks/pey/{$juan->ulid}", PeyConnectionFactory::webhookSecret('nobody'), '{}')->assertStatus(429);
        sendSigned("/webhooks/pey/{$ana->ulid}", PeyConnectionFactory::webhookSecret('nobody'), '{}')->assertStatus(400);
    });
});

describe('confirming a payment', function (): void {
    it('marks the deposit paid once Pey confirms it, and moves the quote on', function (PaymentMethod $method): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote, $method);

        sendWebhook(payAtPey($payment), $quote->worker)->assertOk()->assertExactJson(['status' => 'received']);

        $payment->refresh();

        expect($payment->status)->toBe(PaymentStatus::Paid)
            ->and($payment->paid_centavos)->toBe(750_00)
            ->and($payment->paid_at?->equalTo(now()))->toBeTrue()
            ->and($payment->pey_transaction_id)->not->toBeNull()
            ->and($quote->refresh()->status)->toBe(QuoteStatus::DepositPaid)
            ->and(timelineCount($quote, QuoteEventType::PaymentPaid))->toBe(1)
            ->and(questionsToPey($quote->worker))->toBe(1);

        Mail::assertSent(PaymentSettledMail::class, 1);
    })->with(PaymentMethod::cases());

    it('marks the quote paid when the balance is paid', function (PaymentMethod $method): void {
        $quote = Quote::factory()->for(plumberWhoCharges(), 'worker')->balanceRequested()->create();
        Payment::factory()->for($quote)->paid()->create(['seen_at' => now()]);
        $payment = askToPay($quote, $method);

        sendWebhook(payAtPey($payment), $quote->worker)->assertOk();

        expect($payment->refresh()->kind)->toBe(PaymentKind::Balance)
            ->and($payment->status)->toBe(PaymentStatus::Paid)
            ->and($payment->paid_centavos)->toBe(750_00)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::Paid)
            ->and(timelineCount($quote, QuoteEventType::PaymentPaid))->toBe(1);
    })->with(PaymentMethod::cases());

    it('marks the quote paid at once when the deposit is the whole amount', function (): void {
        $quote = acceptedQuote(['deposit_percent' => 100, 'deposit_centavos' => 1_500_00, 'balance_centavos' => 0]);
        $payment = askToPay($quote, PaymentMethod::Qr);

        sendWebhook(payAtPey($payment), $quote->worker)->assertOk();

        expect($payment->refresh()->paid_centavos)->toBe(1_500_00)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::Paid);
    });

    it('compares the amount without the tip', function (): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote, PaymentMethod::Link);

        $paid = peyFakeFor($quote->worker)->simulatePaymentLinkPayment((string) $payment->pey_payment_link_id, PeyPaymentMethod::Codi, '50.00');
        sendWebhook($paid, $quote->worker)->assertOk();

        expect($paid->transaction->amount->centavos())->toBe(800_00)
            ->and($payment->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and($payment->paid_centavos)->toBe(750_00)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::DepositPaid);
    });

    it('does not believe a webhook: a charge Pey still reports as pending stays pending', function (): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote);

        // A true webhook of another payment, rewritten to name this charge.
        $ana = electrician();
        $other = askToPay(acceptedQuote(['title' => 'Cambio de contactos'], $ana));
        $body = str_replace((string) $other->pey_transaction_id, (string) $payment->pey_transaction_id, payAtPey($other)->webhookBody);

        sendWebhook($body, $quote->worker)->assertOk();

        expect($body)->toContain((string) $payment->pey_transaction_id)
            ->and($payment->refresh()->status)->toBe(PaymentStatus::Pending)
            ->and($payment->paid_centavos)->toBeNull()
            ->and($quote->refresh()->status)->toBe(QuoteStatus::Accepted)
            ->and(questionsToPey($quote->worker))->toBe(1)
            ->and($quote->events()->count())->toBe(1);

        Mail::assertNothingSent();
    });

    it('flags a payment of another amount and never moves the quote', function (): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote, PaymentMethod::Qr);

        // The charge on record is of $760.00. Pey will report $750.00.
        $payment->forceFill(['amount_centavos' => 760_00])->save();

        sendWebhook(payAtPey($payment), $quote->worker)->assertOk();

        expect($payment->refresh()->status)->toBe(PaymentStatus::AmountMismatch)
            ->and($payment->paid_centavos)->toBe(750_00)
            ->and($payment->paid_at)->toBeNull()
            ->and($quote->refresh()->status)->toBe(QuoteStatus::Accepted)
            ->and(timelineCount($quote, QuoteEventType::PaymentAmountMismatch))->toBe(1)
            ->and(timelineCount($quote, QuoteEventType::PaymentPaid))->toBe(0);

        Mail::assertSent(PaymentSettledMail::class, 1);
        Mail::assertSent(PaymentSettledMail::class, static fn (PaymentSettledMail $mail): bool => $mail->hasTo('juan@example.com')
            && $mail->hasSubject('Un pago de "Reparación de fuga en baño" necesita que lo revises'));

        // The client is sent to the worker and cannot ask for another charge.
        $this->get("/q/{$quote->token}")
            ->assertOk()
            ->assertSee('Hay un pago de esta cotización por revisar')
            ->assertDontSee('¿Cómo quieres pagar?');

        $this->post("/q/{$quote->token}/pagos", ['method' => 'push'])->assertSessionHas('payment-error');

        expect(chargesOf($quote))->toHaveCount(1);

        // The worker sees both amounts.
        $this->actingAs($quote->worker)->get("/quotes/{$quote->token}")
            ->assertOk()
            ->assertSee('Llegó un pago con otro monto')
            ->assertSee('El cobro era de $760.00 y Pey reporta un pago de $750.00.');
    });

    it('handles a webhook delivered twice only once', function (PaymentMethod $method): void {
        $quote = acceptedQuote();
        $paid = payAtPey(askToPay($quote, $method));

        sendWebhook($paid, $quote->worker, 'msg_delivered_twice')->assertOk()->assertExactJson(['status' => 'received']);
        sendWebhook($paid, $quote->worker, 'msg_delivered_twice')->assertOk()->assertExactJson(['status' => 'duplicate']);

        expect(questionsToPey($quote->worker))->toBe(1)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::DepositPaid)
            ->and(timelineCount($quote, QuoteEventType::PaymentPaid))->toBe(1)
            ->and($quote->events()->count())->toBe(2);

        Mail::assertSent(PaymentSettledMail::class, 1);
    })->with(PaymentMethod::cases());

    it('makes one transition when two webhooks report the same payment', function (PaymentMethod $method): void {
        $quote = acceptedQuote();
        $paid = payAtPey(askToPay($quote, $method));

        sendWebhook($paid, $quote->worker, 'msg_first')->assertOk()->assertExactJson(['status' => 'received']);
        sendWebhook($paid, $quote->worker, 'msg_second')->assertOk()->assertExactJson(['status' => 'received']);

        expect($quote->refresh()->status)->toBe(QuoteStatus::DepositPaid)
            ->and(timelineCount($quote, QuoteEventType::PaymentPaid))->toBe(1)
            ->and(timelineCount($quote, QuoteEventType::PaymentUnexpected))->toBe(0)
            ->and($quote->events()->count())->toBe(2);

        Mail::assertSent(PaymentSettledMail::class, 1);
    })->with(PaymentMethod::cases());

    it('makes one transition when the job runs twice', function (): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote);
        $transaction = payAtPey($payment)->transaction->id;

        ConfirmPeyTransaction::dispatchSync($quote->worker->ulid, PaymentMethod::Push, $transaction, $transaction);
        ConfirmPeyTransaction::dispatchSync($quote->worker->ulid, PaymentMethod::Push, $transaction, $transaction);

        expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::DepositPaid)
            ->and(timelineCount($quote, QuoteEventType::PaymentPaid))->toBe(1)
            ->and($quote->events()->count())->toBe(2);

        Mail::assertSent(PaymentSettledMail::class, 1);
    });

    it('changes nothing when Pey cannot be asked, and takes the same webhook again', function (): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote);
        $paid = payAtPey($payment);

        peyFakeFor($quote->worker)->failNext(ServerException::fromResponse('GET', '/transaction/{id}', 503, new ApiError('SOME_PEY_ERROR', 'What Pey said.', 'req_123')));

        sendWebhook($paid, $quote->worker, 'msg_pey_was_down')->assertStatus(500);

        expect($payment->refresh()->status)->toBe(PaymentStatus::Pending)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::Accepted);

        sendWebhook($paid, $quote->worker, 'msg_pey_was_down')->assertOk()->assertExactJson(['status' => 'received']);

        expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::DepositPaid);
    });

    it('accepts a payment that arrives after the time to pay ran out', function (PaymentStatus $status): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote);
        $paid = payAtPey($payment);

        $this->travel(10)->minutes();
        $payment->forceFill(['status' => $status])->save();

        sendWebhook($paid, $quote->worker)->assertOk();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and($payment->paid_at?->equalTo(now()->subMinutes(10)))->toBeTrue()
            ->and($quote->refresh()->status)->toBe(QuoteStatus::DepositPaid)
            ->and(timelineCount($quote, QuoteEventType::PaymentPaid))->toBe(1);
    })->with([
        'still pending here' => [PaymentStatus::Pending],
        'already expired here' => [PaymentStatus::Expired],
    ]);

    it('ignores a payment made outside Jale', function (): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote);
        $pey = peyFakeFor($quote->worker);

        $elsewhere = $pey->codi()->createPushNotification(new CreatePushNotificationRequest(
            amount: Amount::fromCentavos(750_00),
            phoneNumber: '3398765432',
            concept: 'Otra cosa',
            expiration: 360,
        ));

        sendWebhook($pey->simulatePushNotificationPayment($elsewhere->transactionId), $quote->worker)->assertOk();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Pending)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::Accepted)
            ->and(questionsToPey($quote->worker))->toBe(0);

        Mail::assertNothingSent();
    });
});

describe('a payment nobody was waiting for', function (): void {
    it('keeps a second payment of the same part and tells the worker, without moving the quote again', function (): void {
        $quote = acceptedQuote();
        $push = askToPay($quote, PaymentMethod::Push);
        $qr = askToPay($quote, PaymentMethod::Qr);

        sendWebhook(payAtPey($push), $quote->worker)->assertOk();
        sendWebhook(payAtPey($qr), $quote->worker)->assertOk();

        expect($push->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and($qr->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::DepositPaid)
            ->and(timelineCount($quote, QuoteEventType::PaymentPaid))->toBe(1)
            ->and(timelineCount($quote, QuoteEventType::PaymentUnexpected))->toBe(1)
            ->and($quote->paidUnexpectedly($qr))->toBeTrue()
            ->and($quote->paidUnexpectedly($push))->toBeFalse();

        Mail::assertSent(PaymentSettledMail::class, 2);
        Mail::assertSent(PaymentSettledMail::class, static fn (PaymentSettledMail $mail): bool => $mail->hasSubject('María López te pagó $750.00'));
        Mail::assertSent(PaymentSettledMail::class, static fn (PaymentSettledMail $mail): bool => $mail->hasSubject('Un pago de "Reparación de fuga en baño" necesita que lo revises'));

        (new PaymentSettledMail($qr))->assertSeeInHtml('Llegó un pago que no se esperaba')->assertSeeInHtml('devuélvele el dinero');

        $this->actingAs($quote->worker)->get("/quotes/{$quote->token}")
            ->assertOk()
            ->assertSee('Llegó un pago que no se esperaba')
            ->assertSee('Puede que tu cliente haya pagado dos veces');
    });

    it('notes a second payment of the same QR code once, and keeps the first', function (): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote, PaymentMethod::Qr);
        $first = payAtPey($payment);
        $second = payAtPey($payment);

        sendWebhook($first, $quote->worker)->assertOk();
        sendWebhook($second, $quote->worker, 'msg_second_payment')->assertOk();
        sendWebhook($second, $quote->worker, 'msg_second_payment_again')->assertOk();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and($payment->pey_transaction_id)->toBe($first->transaction->id)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::DepositPaid)
            ->and(timelineCount($quote, QuoteEventType::PaymentPaid))->toBe(1)
            ->and(timelineCount($quote, QuoteEventType::PaymentUnexpected))->toBe(1);

        Mail::assertSent(PaymentSettledMail::class, 1);
    });

    it('keeps a payment that arrives for a cancelled quote, and leaves it cancelled', function (): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote);
        $paid = payAtPey($payment);

        $this->travel(10)->minutes();
        $quote->forceFill(['status' => QuoteStatus::Cancelled, 'cancelled_at' => now()])->save();

        sendWebhook($paid, $quote->worker)->assertOk();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::Cancelled)
            ->and(timelineCount($quote, QuoteEventType::PaymentUnexpected))->toBe(1)
            ->and(timelineCount($quote, QuoteEventType::PaymentPaid))->toBe(0);

        Mail::assertSent(PaymentSettledMail::class, static fn (PaymentSettledMail $mail): bool => $mail->hasSubject('Un pago de "Reparación de fuga en baño" necesita que lo revises'));
    });
});

describe('one worker and another', function (): void {
    it('does not let a webhook at one worker\'s address touch another worker\'s charge', function (PaymentMethod $method): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote, $method);
        $ana = electrician();

        // Juan's payment, truly paid, reported to Ana's address with Ana's signature.
        sendWebhook(payAtPey($payment), $ana)->assertOk();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Pending)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::Accepted)
            ->and(questionsToPey($ana))->toBe(0)
            ->and(questionsToPey($quote->worker))->toBe(0);

        Mail::assertNothingSent();
    })->with(PaymentMethod::cases());

    it('does not let a worker settle another worker\'s charge with a payment of their own', function (): void {
        $juans = askToPay(acceptedQuote(), PaymentMethod::Qr);
        $ana = electrician();
        $anas = askToPay(acceptedQuote(['title' => 'Cambio de contactos'], $ana), PaymentMethod::Qr);

        // Ana's own paid QR code, rewritten to name Juan's.
        $body = str_replace((string) $anas->pey_qr_id, (string) $juans->pey_qr_id, payAtPey($anas)->webhookBody);

        sendWebhook($body, $ana)->assertOk();

        expect($body)->toContain((string) $juans->pey_qr_id)
            ->and($juans->refresh()->status)->toBe(PaymentStatus::Pending)
            ->and($anas->refresh()->status)->toBe(PaymentStatus::Pending);

        Mail::assertNothingSent();
    });

    it('does not settle a charge with the payment of another charge of the same worker', function (): void {
        $worker = plumberWhoCharges();
        $first = askToPay(acceptedQuote([], $worker), PaymentMethod::Qr);
        $second = askToPay(acceptedQuote(['title' => 'Cambio de llave'], $worker), PaymentMethod::Qr);

        // The second code was paid. The webhook says it was the first.
        $body = str_replace((string) $second->pey_qr_id, (string) $first->pey_qr_id, payAtPey($second)->webhookBody);

        sendWebhook($body, $worker)->assertOk();

        expect($first->refresh()->status)->toBe(PaymentStatus::Pending)
            ->and($second->refresh()->status)->toBe(PaymentStatus::Pending)
            ->and(questionsToPey($worker))->toBe(1);

        Mail::assertNothingSent();
    });

    it('asks Pey with the key of the worker who was paid, and no other', function (): void {
        $quote = acceptedQuote();
        $ana = electrician();
        $default = Pey::fake();

        $payment = askToPay($quote);
        sendWebhook(payAtPey($payment), $quote->worker)->assertOk();

        expect(questionsToPey($quote->worker))->toBe(1)
            ->and(questionsToPey($ana))->toBe(0)
            ->and($default->recordedCalls())->toBe([]);
    });
});

describe('telling the worker', function (): void {
    it('writes the worker an email with the client and the amount, and no phone', function (): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote);

        sendWebhook(payAtPey($payment), $quote->worker)->assertOk();

        Mail::assertSent(PaymentSettledMail::class, static fn (PaymentSettledMail $mail): bool => $mail->hasTo('juan@example.com')
            && $mail->hasSubject('María López te pagó $750.00'));

        expect($payment->refresh()->notified_at)->not->toBeNull();

        (new PaymentSettledMail($payment))
            ->assertSeeInHtml('Te pagaron $750.00')
            ->assertSeeInHtml('María López')
            ->assertSeeInHtml('Reparación de fuga en baño')
            ->assertSeeInHtml('El dinero llegó directo a tu cuenta')
            ->assertSeeInHtml(route('quotes.show', $quote))
            ->assertDontSeeInHtml('3398765432')
            ->assertDontSeeInHtml('5432')
            ->assertDontSeeInHtml('3311112222')
            ->assertDontSeeInHtml('La cotización quedó pagada por completo');
    });

    it('says so when the whole quote is paid', function (): void {
        $quote = Quote::factory()->for(plumberWhoCharges(), 'worker')->balanceRequested()->create();
        $payment = askToPay($quote);

        sendWebhook(payAtPey($payment), $quote->worker)->assertOk();

        (new PaymentSettledMail($payment->refresh()))
            ->assertSeeInHtml('pagó el saldo')
            ->assertSeeInHtml('La cotización quedó pagada por completo');
    });

    it('sends no email to an address that was never verified', function (): void {
        $quote = acceptedQuote();
        $quote->worker->forceFill(['email_verified_at' => null])->save();
        $payment = askToPay($quote);

        sendWebhook(payAtPey($payment), $quote->worker)->assertOk();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and($payment->notified_at)->toBeNull();

        Mail::assertNothingSent();
    });

    it('sends one email when the announcement is handled twice', function (): void {
        $payment = Payment::factory()->for(acceptedQuote())->paid()->create();

        event(new PaymentSettled($payment->id));
        event(new PaymentSettled($payment->id));

        Mail::assertSent(PaymentSettledMail::class, 1);
    });

    it('shows a badge on the menu until the worker opens the quote', function (): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote);
        $worker = $quote->worker;

        $this->actingAs($worker)->get('/dashboard')->assertOk()->assertDontSee('pago nuevo')->assertDontSee('Pago nuevo');

        sendWebhook(payAtPey($payment), $worker)->assertOk();

        expect($worker->newPaymentCount())->toBe(1);

        $this->actingAs($worker)->get('/dashboard')
            ->assertOk()
            ->assertSee('Tienes 1 pago nuevo')
            ->assertSeeInOrder(['Cotizaciones', '1', 'pago nuevo']);

        $this->actingAs($worker)->get('/quotes')->assertOk()->assertSee('Pago nuevo');

        // Opening the quote is seeing the payment. That page marks it once.
        $this->actingAs($worker)->get("/quotes/{$quote->token}")
            ->assertOk()
            ->assertSee('Pago nuevo')
            ->assertSee('Tu cliente pagó')
            ->assertSee('Anticipo pagado');

        expect($payment->refresh()->seen_at)->not->toBeNull()
            ->and($worker->newPaymentCount())->toBe(0);

        $this->actingAs($worker)->get("/quotes/{$quote->token}")->assertOk()->assertDontSee('Pago nuevo');
        $this->actingAs($worker)->get('/quotes')->assertOk()->assertDontSee('Pago nuevo')->assertDontSee('pago nuevo');
        $this->actingAs($worker)->get('/dashboard')->assertOk()->assertDontSee('pago nuevo');
    });

    it('counts only the charges Pey confirmed, and only this worker\'s', function (): void {
        $worker = plumberWhoCharges();
        $quote = acceptedQuote([], $worker);

        Payment::factory()->for($quote)->create(['attempt' => 1]);
        Payment::factory()->for($quote)->lapsed()->create(['attempt' => 2]);
        Payment::factory()->for($quote)->failed()->create(['attempt' => 3, 'pey_transaction_id' => null]);
        Payment::factory()->for($quote)->paid()->create(['attempt' => 4]);
        Payment::factory()->for($quote)->qr()->amountMismatch()->create(['attempt' => 5]);
        Payment::factory()->for($quote)->paid()->create(['attempt' => 6, 'seen_at' => now()]);

        $ana = electrician();
        Payment::factory()->for(acceptedQuote(['title' => 'Cambio de contactos'], $ana))->paid()->create();

        expect($worker->newPaymentCount())->toBe(2)
            ->and($ana->newPaymentCount())->toBe(1);

        $this->actingAs($worker)->get('/dashboard')->assertOk()->assertSee('Tienes 2 pagos nuevos');
        $this->actingAs($worker)->get('/quotes')->assertOk()->assertSee('Pagos nuevos');
        $this->actingAs($ana)->get('/dashboard')->assertOk()->assertSee('Tienes 1 pago nuevo');
    });

    it('does not mark a payment as seen when another worker asks for the quote', function (): void {
        $quote = acceptedQuote();
        $payment = Payment::factory()->for($quote)->paid()->create();

        $this->actingAs(electrician())->get("/quotes/{$quote->token}")->assertNotFound();

        expect($payment->refresh()->seen_at)->toBeNull();
    });
});

describe('what the client sees', function (): void {
    it('shows that the deposit is paid and asks for nothing more', function (): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote);
        $before = $this->getJson("/q/{$quote->token}/pago")->assertOk()->json();

        sendWebhook(payAtPey($payment), $quote->worker)->assertOk();

        $after = $this->getJson("/q/{$quote->token}/pago")->assertOk()->json();

        // The page that was waiting learns that something changed, and stops asking.
        expect($before['open'])->toBeTrue()
            ->and($after['open'])->toBeFalse()
            ->and($after['state'])->not->toBe($before['state']);

        $this->get("/q/{$quote->token}")
            ->assertOk()
            ->assertSee('Estado: Anticipo pagado')
            ->assertSeeInOrder(['✓ Anticipo pagado', '$750.00'])
            ->assertSee('El saldo de $750.00 se paga al terminar el trabajo')
            ->assertDontSee('¿Cómo quieres pagar?')
            ->assertDontSee('Paga el anticipo')
            ->assertDontSee('public-', false);
    });

    it('shows both payments when everything is paid', function (): void {
        $quote = Quote::factory()->for(plumberWhoCharges(), 'worker')->balanceRequested()->create();
        Payment::factory()->for($quote)->paid()->create();

        sendWebhook(payAtPey(askToPay($quote, PaymentMethod::Qr)), $quote->worker)->assertOk();

        $this->get("/q/{$quote->token}")
            ->assertOk()
            ->assertSee('Estado: Pagada')
            ->assertSeeInOrder(['✓ Anticipo pagado', '✓ Saldo pagado'])
            ->assertDontSee('Paga el saldo');
    });

    it('does not show a payment of another amount as paid', function (): void {
        $quote = acceptedQuote();
        Payment::factory()->for($quote)->qr()->amountMismatch()->create();

        $this->get("/q/{$quote->token}")
            ->assertOk()
            ->assertDontSee('✓ Anticipo pagado')
            ->assertDontSee('$700.00');
    });
});

describe('secrets', function (): void {
    beforeEach(function (): void {
        captureLogs();
    });

    it('leaks nothing when a payment is confirmed', function (PaymentMethod $method): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote, $method);

        $responses = [
            sendWebhook(payAtPey($payment), $quote->worker)->assertOk(),
            $this->get("/q/{$quote->token}")->assertOk(),
            $this->actingAs($quote->worker)->get('/dashboard')->assertOk(),
            $this->actingAs($quote->worker)->get("/quotes/{$quote->token}")->assertOk(),
        ];

        expect($payment->refresh()->status)->toBe(PaymentStatus::Paid);

        expectNoSecretOfACharge(everythingVisible($responses));
        expectNoSecretOfACharge(serialize($quote->events()->get()->toArray()).serialize($payment->toArray()));
        expectNoSecretOfACharge((new PaymentSettledMail($payment))->render());
    })->with(PaymentMethod::cases());

    it('leaks nothing when a webhook is refused, matches nothing or cannot be confirmed', function (): void {
        $quote = acceptedQuote();
        $worker = $quote->worker;
        $payment = askToPay($quote);
        $mismatched = askToPay($quote, PaymentMethod::Qr);
        $mismatched->forceFill(['amount_centavos' => 760_00])->save();
        $paid = payAtPey($payment);
        $ana = electrician();

        peyFakeFor($worker)->failNext(ServerException::fromResponse('GET', '/transaction/{id}', 503, new ApiError('SOME_PEY_ERROR', 'What Pey said about 3398765432.', 'req_123')));

        $responses = [
            sendSigned("/webhooks/pey/{$worker->ulid}", PeyConnectionFactory::webhookSecret('nobody'), $paid->webhookBody)->assertStatus(400),
            sendSigned('/webhooks/pey/'.Str::lower((string) Str::ulid()), PeyConnectionFactory::webhookSecret(), $paid->webhookBody)->assertNotFound(),
            sendWebhook($paid, $ana)->assertOk(),
            sendWebhook($paid, $worker)->assertStatus(500),
            sendWebhook(payAtPey($mismatched), $worker)->assertOk(),
            $this->actingAs($worker)->get("/quotes/{$quote->token}")->assertOk(),
        ];

        expect($mismatched->refresh()->status)->toBe(PaymentStatus::AmountMismatch)
            ->and(capturedLogs())
            ->toContain('matches no charge of this worker')
            ->toContain('Pey could not be asked about a transaction (ServerException, HTTP 503).')
            ->not->toContain('What Pey said')
            ->not->toContain('María');

        expectNoSecretOfACharge(everythingVisible($responses));

        foreach ([PeyConnectionFactory::apiKey('An4a'), PeyConnectionFactory::webhookSecret('ana'), PeyConnectionFactory::webhookSecret('nobody')] as $secret) {
            expect(everythingVisible($responses))->not->toContain($secret);
        }
    });

    it('queues the question to Pey with identifiers only', function (): void {
        Queue::fake();
        $quote = acceptedQuote();
        $payment = askToPay($quote);

        sendWebhook(payAtPey($payment), $quote->worker)->assertOk();

        Queue::assertPushed(ConfirmPeyTransaction::class, 1);

        $job = Queue::pushed(ConfirmPeyTransaction::class)->first();
        $serialized = serialize($job);

        expect($job->workerUlid)->toBe($quote->worker->ulid)
            ->and($job->method)->toBe(PaymentMethod::Push)
            ->and($job->payableId)->toBe($payment->pey_transaction_id)
            ->and($job->transactionId)->toBe($payment->pey_transaction_id)
            ->and($serialized)
            ->not->toContain('payment_received')
            ->not->toContain('apiKeyId')
            ->not->toContain('jale_payment')
            ->not->toContain('María');

        expectNoSecretOfACharge($serialized);

        // Nothing was decided while the question waits in the queue.
        expect($payment->refresh()->status)->toBe(PaymentStatus::Pending);
    });

    it('queues one question for each transaction of a payment link', function (): void {
        Queue::fake();
        $quote = acceptedQuote();
        $payment = askToPay($quote, PaymentMethod::Link);
        $paid = payAtPey($payment);

        sendWebhook($paid, $quote->worker)->assertOk();

        Queue::assertPushed(ConfirmPeyTransaction::class, 1);
        Queue::assertPushed(ConfirmPeyTransaction::class, static fn (ConfirmPeyTransaction $job): bool => $job->method === PaymentMethod::Link
            && $job->payableId === $payment->pey_payment_link_id
            && $job->transactionId === $paid->transaction->id);
    });

    it('announces a settled payment with its id and nothing else', function (): void {
        Event::fake([PaymentSettled::class]);
        $quote = acceptedQuote();
        $payment = askToPay($quote);

        sendWebhook(payAtPey($payment), $quote->worker)->assertOk();

        Event::assertDispatchedTimes(PaymentSettled::class, 1);
        Event::assertDispatched(PaymentSettled::class, static fn (PaymentSettled $event): bool => get_object_vars($event) === ['paymentId' => $payment->id]);
    });
});

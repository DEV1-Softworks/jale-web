<?php

declare(strict_types=1);

use App\Actions\ReconcilePayment;
use App\Enums\PaymentMethod;
use App\Enums\PaymentPhase;
use App\Enums\PaymentStatus;
use App\Enums\PeyConnectionStatus;
use App\Enums\QuoteEventType;
use App\Enums\QuoteStatus;
use App\Jobs\ReconcilePeyPayment;
use App\Mail\PaymentSettledMail;
use App\Models\Payment;
use App\Models\Quote;
use App\Models\User;
use Dev1\Pey\Dto\Request\CreatePaymentLinkRequest;
use Dev1\Pey\Dto\Request\CreatePushNotificationRequest;
use Dev1\Pey\Dto\Request\CreateQrRequest;
use Dev1\Pey\Exception\AuthenticationException;
use Dev1\Pey\Exception\ForbiddenException;
use Dev1\Pey\Exception\NetworkException;
use Dev1\Pey\Exception\NotFoundException;
use Dev1\Pey\Exception\ServerException;
use Dev1\Pey\Http\ApiError;
use Dev1\Pey\Laravel\Facades\Pey;
use Dev1\Pey\Laravel\Testing\InteractsWithPey;
use Dev1\Pey\Money\Amount;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

// A webhook can be lost, and a charge nobody pays must end. Every minute the
// scheduler asks Pey about the charges that are about to expire or already
// have, with each worker's own key, and only ever reads.

uses(InteractsWithPey::class);

/**
 * What the scheduler does every minute.
 */
function reconcile(): void
{
    test()->artisan('jale:reconcile-payments')->assertSuccessful();
}

/**
 * How many times each thing was asked of Pey with this worker's key.
 *
 * @return array<string, int>
 */
function askedOfPey(User $worker): array
{
    $asked = [];

    foreach (peyFakeFor($worker)->recordedCalls() as $call) {
        $asked[$call->method] = ($asked[$call->method] ?? 0) + 1;
    }

    ksort($asked);

    return $asked;
}

/**
 * The one request that creates a charge of each kind.
 */
function creation(PaymentMethod $method): string
{
    return match ($method) {
        PaymentMethod::Push => 'codi.createPushNotification',
        PaymentMethod::Qr => 'codi.createQr',
        PaymentMethod::Link => 'paymentLinks.create',
    };
}

/**
 * Moves the clock to $seconds after the charge's time to pay ended (before
 * it, when negative).
 */
function travelPastExpiry(Payment $payment, int $seconds): void
{
    test()->travelTo($payment->expires_at->copy()->addSeconds($seconds));
}

/**
 * The client asks for a notification and the connection to Pey breaks.
 * $reachedPey says whether Pey had created the charge by then.
 */
function askToPayWithoutAnAnswer(Quote $quote, bool $reachedPey): Payment
{
    $error = NetworkException::create('POST', '/codi/pn', true, 'RuntimeException', 'Connection timed out');
    $pey = peyFakeFor($quote->worker);

    $reachedPey ? $pey->failNextAfterProcessing($error) : $pey->failNext($error);

    test()->post("/q/{$quote->token}/pagos", ['method' => 'push'])->assertRedirect("/q/{$quote->token}#pago");

    return Payment::query()->whereBelongsTo($quote)->latest('id')->firstOrFail();
}

/**
 * An error Pey answers to a question.
 *
 * @param  class-string<ServerException|AuthenticationException|ForbiddenException|NotFoundException>  $class
 */
function answerError(string $class, int $status): Throwable
{
    return $class::fromResponse('GET', '/transaction/{id}', $status, new ApiError('SOME_PEY_ERROR', 'What Pey said about 3398765432.', 'req_123'));
}

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-12-04 10:00:00', 'America/Mexico_City'));
    Pey::fake();
    Mail::fake();
});

describe('which charges are checked', function (): void {
    it('asks nothing about a charge the client still has time to pay', function (PaymentMethod $method): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote, $method);

        travelPastExpiry($payment, -181);
        reconcile();

        expect(askedOfPey($quote->worker))->toBe([creation($method) => 1])
            ->and($payment->refresh()->status)->toBe(PaymentStatus::Pending);
    })->with(PaymentMethod::cases());

    it('asks about a charge in its last three minutes, and leaves it waiting', function (PaymentMethod $method, string $question): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote, $method);

        travelPastExpiry($payment, -180);
        reconcile();

        expect(askedOfPey($quote->worker))->toBe([creation($method) => 1, $question => 1])
            ->and($payment->refresh()->phase())->toBe(PaymentPhase::Waiting)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::Accepted)
            ->and($quote->events()->count())->toBe(1);
    })->with([
        'a notification' => [PaymentMethod::Push, 'transactions.get'],
        'a QR code' => [PaymentMethod::Qr, 'transactions.listForCodiQr'],
        'a link' => [PaymentMethod::Link, 'paymentLinks.get'],
    ]);

    it('leaves alone a charge that is still being sent', function (): void {
        Queue::fake();
        $payment = Payment::factory()->for(acceptedQuote())->sending()->create();

        $this->travel(Payment::SENDING_GRACE_SECONDS - 1)->seconds();
        reconcile();

        Queue::assertNothingPushed();

        $this->travel(1)->seconds();
        reconcile();

        Queue::assertPushed(ReconcilePeyPayment::class, 1);
        Queue::assertPushed(ReconcilePeyPayment::class, static fn (ReconcilePeyPayment $job): bool => $job->paymentId === $payment->id);
    });

    it('asks nothing when it is run for a charge that is still being sent', function (): void {
        $quote = acceptedQuote();
        $payment = Payment::factory()->for($quote)->sending()->create();

        app(ReconcilePayment::class)->handle($payment->id);

        expect(askedOfPey($quote->worker))->toBe([])
            ->and($payment->refresh()->status)->toBe(PaymentStatus::Pending);
    });

    it('asks nothing when it is run for a charge that is already closed', function (string $state): void {
        $quote = acceptedQuote();
        $payment = Payment::factory()->for($quote)->{$state}()->create();
        $status = $payment->status;

        $this->travel(1)->hours();
        app(ReconcilePayment::class)->handle($payment->id);

        expect(askedOfPey($quote->worker))->toBe([])
            ->and($payment->refresh()->status)->toBe($status)
            ->and($quote->events()->count())->toBe(0);
    })->with(['paid', 'failed', 'amountMismatch', 'expired']);

    it('checks no charge that is paid, expired, failed or of another amount', function (string $state): void {
        Queue::fake();
        Payment::factory()->for(acceptedQuote())->lapsed()->{$state}()->create();

        $this->travel(1)->hours();
        reconcile();

        Queue::assertNothingPushed();
    })->with(['paid', 'failed', 'amountMismatch', 'expired']);

    it('asks nothing for a worker Pey no longer takes the key of, or who has none', function (?PeyConnectionStatus $status): void {
        Queue::fake();
        $quote = acceptedQuote();
        Payment::factory()->for($quote)->lapsed()->create();

        $status === null
            ? $quote->worker->peyConnection()->delete()
            : $quote->worker->peyConnection()->update(['status' => $status]);

        $this->travel(1)->hours();
        reconcile();

        Queue::assertNothingPushed();
    })->with([
        'a rejected key' => [PeyConnectionStatus::Rejected],
        'no account' => [null],
    ]);

    it('queues one check for each charge, with its id and nothing else', function (): void {
        Queue::fake();
        $quote = acceptedQuote();
        $payment = Payment::factory()->for($quote)->lapsed()->create();
        Payment::factory()->for($quote)->lapsed()->qr()->create(['attempt' => 2]);

        reconcile();

        Queue::assertPushed(ReconcilePeyPayment::class, 2);

        $job = new ReconcilePeyPayment($payment->id);

        expect(get_object_vars($job))->toMatchArray(['paymentId' => $payment->id])
            ->and($job->uniqueId())->toBe((string) $payment->id)
            ->and($job->tries)->toBe(1);

        expectNoSecretOfACharge(serialize($job));
    });

    it('is run by the scheduler every minute', function (): void {
        $events = collect(app(Schedule::class)->events())
            ->filter(static fn ($event): bool => str_contains((string) $event->command, 'jale:reconcile-payments'));

        expect($events)->toHaveCount(1)
            ->and($events->first()->expression)->toBe('* * * * *')
            ->and($events->first()->withoutOverlapping)->toBeTrue();
    });
});

describe('a webhook that never arrives', function (): void {
    it('finds the payment at Pey and moves the quote on', function (PaymentMethod $method, array $questions): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote, $method);
        payAtPey($payment);

        travelPastExpiry($payment, -170);
        reconcile();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and($payment->paid_centavos)->toBe(750_00)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::DepositPaid)
            ->and(timelineCount($quote, QuoteEventType::PaymentPaid))->toBe(1)
            // One question to find it, and ConfirmPayment's own to believe it.
            ->and(askedOfPey($quote->worker))->toBe([creation($method) => 1] + $questions);

        Mail::assertSent(PaymentSettledMail::class, 1);

        // Nothing is asked about a charge that is settled.
        $this->travel(1)->minutes();
        reconcile();
        $this->travel(10)->minutes();
        reconcile();

        expect(askedOfPey($quote->worker))->toBe([creation($method) => 1] + $questions)
            ->and(timelineCount($quote, QuoteEventType::PaymentPaid))->toBe(1)
            ->and(timelineCount($quote, QuoteEventType::PaymentExpired))->toBe(0);

        Mail::assertSent(PaymentSettledMail::class, 1);
    })->with([
        'a notification' => [PaymentMethod::Push, ['transactions.get' => 2]],
        'a QR code' => [PaymentMethod::Qr, ['transactions.get' => 1, 'transactions.listForCodiQr' => 1]],
        'a link' => [PaymentMethod::Link, ['paymentLinks.get' => 1, 'transactions.get' => 1]],
    ]);

    it('finds a payment made in the last second, after the time ran out', function (PaymentMethod $method): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote, $method);

        travelPastExpiry($payment, -1);
        payAtPey($payment);

        travelPastExpiry($payment, Payment::SETTLE_GRACE_SECONDS + 30);
        reconcile();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::DepositPaid)
            ->and(timelineCount($quote, QuoteEventType::PaymentExpired))->toBe(0);
    })->with(PaymentMethod::cases());

    it('makes one transition when the webhook arrives after all', function (): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote);
        $paid = payAtPey($payment);

        travelPastExpiry($payment, -60);
        reconcile();
        sendWebhook($paid, $quote->worker)->assertOk();
        reconcile();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and(timelineCount($quote, QuoteEventType::PaymentPaid))->toBe(1)
            ->and(timelineCount($quote, QuoteEventType::PaymentUnexpected))->toBe(0)
            ->and($quote->events()->count())->toBe(2);

        Mail::assertSent(PaymentSettledMail::class, 1);
    });

    it('makes one transition when the check runs twice', function (): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote);
        payAtPey($payment);

        ReconcilePeyPayment::dispatchSync($payment->id);
        ReconcilePeyPayment::dispatchSync($payment->id);

        expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and(timelineCount($quote, QuoteEventType::PaymentPaid))->toBe(1)
            ->and($quote->events()->count())->toBe(2);

        Mail::assertSent(PaymentSettledMail::class, 1);
    });

    it('flags a payment of another amount and never moves the quote', function (): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote, PaymentMethod::Qr);

        // The charge on record is of $760.00. Pey will report $750.00.
        $payment->forceFill(['amount_centavos' => 760_00])->save();
        payAtPey($payment);

        travelPastExpiry($payment, Payment::SETTLE_GRACE_SECONDS + 30);
        reconcile();

        expect($payment->refresh()->status)->toBe(PaymentStatus::AmountMismatch)
            ->and($payment->paid_centavos)->toBe(750_00)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::Accepted)
            ->and(timelineCount($quote, QuoteEventType::PaymentAmountMismatch))->toBe(1)
            ->and(timelineCount($quote, QuoteEventType::PaymentExpired))->toBe(0);
    });

    it('keeps the first payment of a QR code scanned twice, and notes the second once', function (): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote, PaymentMethod::Qr);
        $first = payAtPey($payment)->transaction->id;
        $second = payAtPey($payment)->transaction->id;

        travelPastExpiry($payment, -60);
        reconcile();
        reconcile();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and([$first, $second])->toContain($payment->pey_transaction_id)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::DepositPaid)
            ->and(timelineCount($quote, QuoteEventType::PaymentPaid))->toBe(1)
            ->and(timelineCount($quote, QuoteEventType::PaymentUnexpected))->toBe(1);
    });

    it('asks each worker\'s own Pey about that worker\'s charges, and no other', function (): void {
        $juans = acceptedQuote();
        $anas = acceptedQuote(worker: electrician());
        $fromJuan = askToPay($juans);
        $fromAna = askToPay($anas);
        payAtPey($fromJuan);
        payAtPey($fromAna);

        travelPastExpiry($fromAna, -60);
        reconcile();

        $asked = static fn (User $worker): array => collect(peyFakeFor($worker)->callsTo('transactions.get'))
            ->map(static fn ($call): mixed => $call->arguments[0])
            ->unique()
            ->values()
            ->all();

        expect($fromJuan->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and($fromAna->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and($asked($juans->worker))->toBe([$fromJuan->pey_transaction_id])
            ->and($asked($anas->worker))->toBe([$fromAna->pey_transaction_id])
            ->and($juans->refresh()->status)->toBe(QuoteStatus::DepositPaid)
            ->and($anas->refresh()->status)->toBe(QuoteStatus::DepositPaid);
    });
});

describe('a charge nobody paid', function (): void {
    it('expires a minute after its time, once Pey says nobody paid it', function (PaymentMethod $method, string $question): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote, $method);

        // Its time passed, and a payment made in time could still show up.
        travelPastExpiry($payment, Payment::SETTLE_GRACE_SECONDS);
        reconcile();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Pending)
            ->and($payment->phase())->toBe(PaymentPhase::Lapsed)
            ->and(askedOfPey($quote->worker))->toBe([creation($method) => 1, $question => 1]);

        $this->travel(1)->seconds();
        reconcile();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Expired)
            ->and($payment->phase())->toBe(PaymentPhase::Expired)
            ->and($payment->paid_at)->toBeNull()
            ->and($quote->refresh()->status)->toBe(QuoteStatus::Accepted)
            ->and(timelineCount($quote, QuoteEventType::PaymentExpired))->toBe(1)
            ->and(askedOfPey($quote->worker))->toBe([creation($method) => 1, $question => 2]);

        // It is over: nothing more is asked or written.
        $this->travel(1)->minutes();
        reconcile();
        $this->travel(1)->days();
        reconcile();

        expect(askedOfPey($quote->worker))->toBe([creation($method) => 1, $question => 2])
            ->and(timelineCount($quote, QuoteEventType::PaymentExpired))->toBe(1);

        Mail::assertNothingSent();
    })->with([
        'a notification' => [PaymentMethod::Push, 'transactions.get'],
        'a QR code' => [PaymentMethod::Qr, 'transactions.listForCodiQr'],
        'a link' => [PaymentMethod::Link, 'paymentLinks.get'],
    ]);

    it('writes it once in the timeline when two checks run', function (): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote);

        travelPastExpiry($payment, Payment::SETTLE_GRACE_SECONDS + 1);
        ReconcilePeyPayment::dispatchSync($payment->id);
        ReconcilePeyPayment::dispatchSync($payment->id);

        expect($payment->refresh()->status)->toBe(PaymentStatus::Expired)
            ->and(timelineCount($quote, QuoteEventType::PaymentExpired))->toBe(1)
            ->and($quote->events()->where('type', QuoteEventType::PaymentExpired)->firstOrFail()->meta)
            ->toBe(['payment' => $payment->ulid, 'kind' => 'deposit', 'method' => 'push']);
    });

    it('tells the worker and the client, and the client can ask again', function (): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote);

        travelPastExpiry($payment, Payment::SETTLE_GRACE_SECONDS + 1);
        reconcile();

        $this->actingAs($quote->worker)
            ->get("/quotes/{$quote->token}")
            ->assertOk()
            ->assertSeeText('Vencido')
            ->assertSeeText('Un cobro venció sin pagarse');

        auth()->logout();

        $this->get("/q/{$quote->token}")
            ->assertOk()
            ->assertSeeText('El cobro anterior venció sin pagarse. Pide otro cuando estés listo.')
            ->assertSeeText('¿Cómo quieres pagar?');

        $again = askToPay($quote);

        expect($again->attempt)->toBe(2)
            ->and($again->phase())->toBe(PaymentPhase::Waiting)
            ->and(askedOfPey($quote->worker)['codi.createPushNotification'])->toBe(2);
    });

    it('does not expire a charge while Pey cannot be asked', function (): void {
        captureLogs();
        $quote = acceptedQuote();
        $payment = askToPay($quote);

        travelPastExpiry($payment, 300);
        peyFakeFor($quote->worker)->failNext(answerError(ServerException::class, 503));
        reconcile();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Pending)
            ->and(timelineCount($quote, QuoteEventType::PaymentExpired))->toBe(0)
            ->and(capturedLogs())
            ->toContain('A pending charge could not be checked with Pey.')
            ->toContain('ServerException, HTTP 503')
            ->not->toContain('What Pey said');

        $this->travel(1)->minutes();
        reconcile();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Expired);
    });

    it('marks the worker\'s account when Pey no longer takes the key, and stops asking', function (string $class, int $status): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote);

        travelPastExpiry($payment, 300);
        peyFakeFor($quote->worker)->failNext(answerError($class, $status));
        reconcile();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Pending)
            ->and($quote->worker->peyConnection()->firstOrFail()->status)->toBe(PeyConnectionStatus::Rejected)
            ->and(askedOfPey($quote->worker))->toBe(['codi.createPushNotification' => 1, 'transactions.get' => 1]);

        $this->travel(1)->minutes();
        reconcile();

        expect(askedOfPey($quote->worker))->toBe(['codi.createPushNotification' => 1, 'transactions.get' => 1])
            ->and($payment->refresh()->status)->toBe(PaymentStatus::Pending);

        // The worker connects again: the charge is checked and closed.
        $quote->worker->peyConnection()->update(['status' => PeyConnectionStatus::Connected]);
        reconcile();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Expired);
    })->with([
        'a key that is not valid' => [AuthenticationException::class, 401],
        'a key that may not do this' => [ForbiddenException::class, 403],
    ]);

    it('takes a charge Pey does not know for unpaid', function (): void {
        captureLogs();
        $quote = acceptedQuote();
        $payment = askToPay($quote);

        travelPastExpiry($payment, Payment::SETTLE_GRACE_SECONDS + 1);
        peyFakeFor($quote->worker)->failNext(answerError(NotFoundException::class, 404));
        reconcile();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Expired)
            ->and(capturedLogs())->toContain('Pey does not know a charge it had answered for.');
    });

    it('still settles a charge that is paid after it expired', function (PaymentMethod $method): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote, $method);

        travelPastExpiry($payment, Payment::SETTLE_GRACE_SECONDS + 1);
        reconcile();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Expired);

        // A link never expires at Pey, and a webhook can be hours late.
        $this->travel(2)->hours();
        sendWebhook(payAtPey($payment), $quote->worker)->assertOk();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::DepositPaid)
            ->and(timelineCount($quote, QuoteEventType::PaymentExpired))->toBe(1)
            ->and(timelineCount($quote, QuoteEventType::PaymentPaid))->toBe(1);
    })->with(PaymentMethod::cases());
});

describe('a charge Pey never answered', function (): void {
    it('finds the notification the client paid, by its reference, and sends nothing again', function (): void {
        $quote = acceptedQuote();
        $pey = peyFakeFor($quote->worker);
        $payment = askToPayWithoutAnAnswer($quote, reachedPey: true);

        expect($payment->phase())->toBe(PaymentPhase::Unknown)
            ->and($payment->pey_transaction_id)->toBeNull();

        // The notification reached the phone, and the client approved it.
        $transaction = $pey->transactions()->listForApiKey()->items[0]->id;
        $pey->simulatePushNotificationPayment($transaction);
        $before = askedOfPey($quote->worker);

        $this->travel(Payment::SENDING_GRACE_SECONDS)->seconds();
        reconcile();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and($payment->pey_transaction_id)->toBe($transaction)
            ->and($payment->outcome_unknown)->toBeFalse()
            ->and($payment->paid_centavos)->toBe(750_00)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::DepositPaid)
            ->and(timelineCount($quote, QuoteEventType::PaymentPaid))->toBe(1)
            ->and(askedOfPey($quote->worker))->toBe([
                'codi.createPushNotification' => 1,
                'transactions.get' => 1,
                'transactions.listForApiKey' => $before['transactions.listForApiKey'] + 1,
            ]);
    });

    it('writes down a notification that is still waiting, so that its webhook is believed', function (): void {
        $quote = acceptedQuote();
        $pey = peyFakeFor($quote->worker);
        $payment = askToPayWithoutAnAnswer($quote, reachedPey: true);
        $transaction = $pey->transactions()->listForApiKey()->items[0]->id;

        $this->travel(Payment::SENDING_GRACE_SECONDS)->seconds();
        reconcile();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Pending)
            ->and($payment->pey_transaction_id)->toBe($transaction)
            // Still no answer to show the client: nothing new can be asked.
            ->and($payment->phase())->toBe(PaymentPhase::Unknown)
            // Pey listed it as pending: there was nothing to confirm.
            ->and(askedOfPey($quote->worker))->not->toHaveKey('transactions.get');

        sendWebhook($pey->simulatePushNotificationPayment($transaction), $quote->worker)->assertOk();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::DepositPaid);
    });

    it('finds a paid QR code or link by its reference', function (PaymentMethod $method): void {
        $quote = acceptedQuote();
        $pey = peyFakeFor($quote->worker);
        $payment = Payment::factory()->for($quote)->outcomeUnknown()->create(['method' => $method]);
        $reference = ['jale_payment' => $payment->ulid];
        $amount = Amount::fromCentavos(750_00);

        if ($method === PaymentMethod::Qr) {
            $id = $pey->codi()->createQr(new CreateQrRequest(amount: $amount, concept: 'Anticipo', expiration: 360, metadata: $reference))->id;
            $pey->simulateQrPayment($id);
        } else {
            $id = $pey->paymentLinks()->create(new CreatePaymentLinkRequest(
                amount: $amount,
                successUrl: 'https://jale.example/q/x',
                backUrl: 'https://jale.example/q/x',
                metadata: $reference,
            ))->id;
            $pey->simulatePaymentLinkPayment($id);
        }

        $this->travel(Payment::SENDING_GRACE_SECONDS)->seconds();
        reconcile();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and($payment->peyId())->toBe($id)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::DepositPaid)
            ->and(timelineCount($quote, QuoteEventType::PaymentPaid))->toBe(1);
    })->with([PaymentMethod::Qr, PaymentMethod::Link]);

    it('expires once it could no longer be paid and Pey shows nothing, and only then can the client ask again', function (bool $reachedPey): void {
        $quote = acceptedQuote();
        $payment = askToPayWithoutAnAnswer($quote, $reachedPey);
        $deadline = Payment::SENDING_GRACE_SECONDS + Payment::EXPIRATION_SECONDS + Payment::SETTLE_GRACE_SECONDS;

        $this->travel($deadline)->seconds();
        reconcile();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Pending)
            ->and($payment->phase())->toBe(PaymentPhase::Unknown);

        $this->post("/q/{$quote->token}/pagos", ['method' => 'qr'])->assertRedirect();

        expect(chargesOf($quote))->toHaveCount(1);

        $this->travel(1)->seconds();
        reconcile();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Expired)
            ->and($payment->outcome_unknown)->toBeFalse()
            ->and(timelineCount($quote, QuoteEventType::PaymentExpired))->toBe(1)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::Accepted)
            // Only ever read: the one request that left is still the only one.
            ->and(askedOfPey($quote->worker)['codi.createPushNotification'])->toBe(1);

        $again = askToPay($quote, PaymentMethod::Qr);

        expect($again->attempt)->toBe(2)
            ->and($again->phase())->toBe(PaymentPhase::Waiting);
    })->with([
        'a request that never reached Pey' => [false],
        'a notification nobody approved' => [true],
    ]);

    it('expires a charge that never left', function (): void {
        $quote = acceptedQuote();
        $payment = Payment::factory()->for($quote)->sending()->create(['send_started_at' => null]);
        $deadline = Payment::SENDING_GRACE_SECONDS + Payment::EXPIRATION_SECONDS + Payment::SETTLE_GRACE_SECONDS;

        $this->travel($deadline + 1)->seconds();
        reconcile();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Expired)
            ->and(askedOfPey($quote->worker))->toBe(['transactions.listForApiKey' => 1]);
    });

    it('never takes a transaction of another worker for it', function (): void {
        $quote = acceptedQuote();
        $ana = electrician();
        $payment = askToPayWithoutAnAnswer($quote, reachedPey: false);

        // Ana charges with her own key and writes Juan's reference on it.
        $anasPey = peyFakeFor($ana);
        $hers = $anasPey->codi()->createPushNotification(new CreatePushNotificationRequest(
            amount: Amount::fromCentavos(750_00),
            phoneNumber: '3398765432',
            concept: 'Anticipo',
            expiration: 360,
            metadata: ['jale_payment' => $payment->ulid],
        ))->transactionId;
        $anasPey->simulatePushNotificationPayment($hers);
        $askedOfAna = askedOfPey($ana);

        $this->travel(Payment::SENDING_GRACE_SECONDS)->seconds();
        reconcile();
        $this->travel(1)->hours();
        reconcile();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Expired)
            ->and($payment->pey_transaction_id)->toBeNull()
            ->and($quote->refresh()->status)->toBe(QuoteStatus::Accepted)
            ->and(askedOfPey($ana))->toBe($askedOfAna);
    });

    it('tells apart two charges Pey never answered, by the reference of each', function (): void {
        $worker = plumberWhoCharges();
        $first = acceptedQuote(worker: $worker);
        $second = acceptedQuote(worker: $worker);
        $pey = peyFakeFor($worker);

        $unpaid = askToPayWithoutAnAnswer($first, reachedPey: true);
        $itsTransaction = $pey->transactions()->listForApiKey()->items[0]->id;
        $paid = askToPayWithoutAnAnswer($second, reachedPey: true);
        $paidTransaction = $pey->transactions()->listForApiKey()->items[0]->id;

        // The newest transaction of the worker is the one of the second charge.
        $pey->simulatePushNotificationPayment($paidTransaction);

        $this->travel(Payment::SENDING_GRACE_SECONDS)->seconds();
        reconcile();

        expect($itsTransaction)->not->toBe($paidTransaction)
            ->and($unpaid->refresh()->status)->toBe(PaymentStatus::Pending)
            ->and($unpaid->pey_transaction_id)->toBe($itsTransaction)
            ->and($first->refresh()->status)->toBe(QuoteStatus::Accepted)
            ->and($paid->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and($paid->pey_transaction_id)->toBe($paidTransaction)
            ->and($second->refresh()->status)->toBe(QuoteStatus::DepositPaid);
    });

    it('does not take a transaction older than the charge for it', function (): void {
        $quote = acceptedQuote();
        $pey = peyFakeFor($quote->worker);
        $payment = Payment::factory()->for($quote)->outcomeUnknown()->create([
            'send_started_at' => now()->addMinutes(10),
            'expires_at' => now()->addMinutes(16),
        ]);

        // Paid ten minutes before the charge was sent, with its reference.
        $old = $pey->codi()->createPushNotification(new CreatePushNotificationRequest(
            amount: Amount::fromCentavos(750_00),
            phoneNumber: '3398765432',
            concept: 'Anticipo',
            expiration: 360,
            metadata: ['jale_payment' => $payment->ulid],
        ))->transactionId;
        $pey->simulatePushNotificationPayment($old);

        $this->travel(10 * 60 + Payment::SENDING_GRACE_SECONDS)->seconds();
        reconcile();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Pending)
            ->and($payment->pey_transaction_id)->toBeNull()
            ->and($quote->refresh()->status)->toBe(QuoteStatus::Accepted);
    });

    it('reads the latest 400 transactions of the worker and no more', function (): void {
        captureLogs();
        $quote = acceptedQuote();
        $pey = peyFakeFor($quote->worker);
        $payment = askToPayWithoutAnAnswer($quote, reachedPey: true);

        $another = new CreatePushNotificationRequest(amount: Amount::fromCentavos(1_00), phoneNumber: '5511223344', concept: 'Otro', expiration: 360);

        for ($i = 0; $i < 400; $i++) {
            $pey->codi()->createPushNotification($another);
        }

        $this->travel(Payment::SENDING_GRACE_SECONDS)->seconds();
        reconcile();

        expect($payment->refresh()->pey_transaction_id)->toBeNull()
            ->and(askedOfPey($quote->worker)['transactions.listForApiKey'])->toBe(5)
            ->and(capturedLogs())->toContain('The search stopped.');
    });

    it('finds the charge among 399 newer transactions', function (): void {
        $quote = acceptedQuote();
        $pey = peyFakeFor($quote->worker);
        $payment = askToPayWithoutAnAnswer($quote, reachedPey: true);

        $another = new CreatePushNotificationRequest(amount: Amount::fromCentavos(1_00), phoneNumber: '5511223344', concept: 'Otro', expiration: 360);

        for ($i = 0; $i < 399; $i++) {
            $pey->codi()->createPushNotification($another);
        }

        $this->travel(Payment::SENDING_GRACE_SECONDS)->seconds();
        reconcile();

        expect($payment->refresh()->pey_transaction_id)->not->toBeNull()
            ->and(askedOfPey($quote->worker)['transactions.listForApiKey'])->toBe(5);
    });

    it('does not take a transaction of another kind for it', function (): void {
        captureLogs();
        $quote = acceptedQuote();
        $pey = peyFakeFor($quote->worker);
        $payment = askToPayWithoutAnAnswer($quote, reachedPey: false);

        // A QR code with the reference of a notification.
        $qr = $pey->codi()->createQr(new CreateQrRequest(
            amount: Amount::fromCentavos(750_00),
            concept: 'Anticipo',
            expiration: 360,
            metadata: ['jale_payment' => $payment->ulid],
        ))->id;
        $pey->simulateQrPayment($qr);

        $this->travel(Payment::SENDING_GRACE_SECONDS)->seconds();
        reconcile();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Pending)
            ->and($payment->pey_transaction_id)->toBeNull()
            ->and($payment->pey_qr_id)->toBeNull()
            ->and($quote->refresh()->status)->toBe(QuoteStatus::Accepted)
            ->and(capturedLogs())->toContain('A transaction carries the reference of a charge of another kind.');
    });

    it('does not take the transaction of another charge for it', function (): void {
        $quote = acceptedQuote();
        $pey = peyFakeFor($quote->worker);
        $payment = askToPayWithoutAnAnswer($quote, reachedPey: true);
        $transaction = $pey->transactions()->listForApiKey()->items[0]->id;

        // The same transaction is already on another charge.
        $other = Payment::factory()->for(acceptedQuote(worker: $quote->worker))->create(['pey_transaction_id' => $transaction]);
        $pey->simulatePushNotificationPayment($transaction);

        $this->travel(Payment::SENDING_GRACE_SECONDS)->seconds();
        reconcile();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Pending)
            ->and($payment->pey_transaction_id)->toBeNull()
            ->and($other->refresh()->pey_transaction_id)->toBe($transaction);
    });
});

describe('secrets', function (): void {
    it('leaks nothing when a charge is found paid, expires or cannot be checked', function (): void {
        captureLogs();
        $quote = acceptedQuote();
        $worker = $quote->worker;

        // Found paid without a webhook.
        $paid = askToPay($quote, PaymentMethod::Qr);
        payAtPey($paid);
        travelPastExpiry($paid, -60);
        reconcile();

        // Never answered, then expired.
        $balance = acceptedQuote(['status' => QuoteStatus::Accepted], $worker);
        $unknown = askToPayWithoutAnAnswer($balance, reachedPey: true);
        $this->travel(1)->hours();
        reconcile();

        // Pey down, then the key rejected.
        $third = acceptedQuote([], $worker);
        $pending = askToPay($third);
        travelPastExpiry($pending, 300);
        peyFakeFor($worker)->failNext(answerError(ServerException::class, 503));
        reconcile();
        peyFakeFor($worker)->failNext(answerError(AuthenticationException::class, 401));
        reconcile();

        expect($paid->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and($unknown->refresh()->status)->toBe(PaymentStatus::Expired)
            ->and($pending->refresh()->status)->toBe(PaymentStatus::Pending)
            ->and(capturedLogs())->toContain('A pending charge could not be checked with Pey.');

        expectNoSecretOfACharge(capturedLogs());
        expectNoSecretOfACharge((string) json_encode($quote->events()->get()->all()).json_encode($balance->events()->get()->all()));
    });
});

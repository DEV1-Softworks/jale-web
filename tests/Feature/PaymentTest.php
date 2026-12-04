<?php

declare(strict_types=1);

use App\Actions\SendPaymentToPey;
use App\Enums\PaymentFailure;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\PaymentPhase;
use App\Enums\PaymentStatus;
use App\Enums\PeyConnectionStatus;
use App\Enums\QuoteEventType;
use App\Enums\QuoteStatus;
use App\Models\Payment;
use App\Models\PeyConnection;
use App\Models\Quote;
use App\Models\User;
use Database\Factories\PeyConnectionFactory;
use Dev1\Pey\Dto\Request\CreatePaymentLinkRequest;
use Dev1\Pey\Dto\Request\CreatePushNotificationRequest;
use Dev1\Pey\Dto\Request\CreateQrRequest;
use Dev1\Pey\Exception\ApiException;
use Dev1\Pey\Exception\AuthenticationException;
use Dev1\Pey\Exception\ConflictException;
use Dev1\Pey\Exception\ForbiddenException;
use Dev1\Pey\Exception\NetworkException;
use Dev1\Pey\Exception\RateLimitedException;
use Dev1\Pey\Exception\ServerException;
use Dev1\Pey\Exception\ValidationException;
use Dev1\Pey\Http\ApiError;
use Dev1\Pey\Laravel\Facades\Pey;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/**
 * Juan the plumber, with his own Pey account connected.
 */
function plumberWhoCharges(): User
{
    $worker = plumber();
    PeyConnection::factory()->for($worker, 'worker')->create();

    return $worker;
}

/**
 * A quote of $1,500.00 that María accepted with the phone 33 9876 5432. The
 * deposit is $750.00. The worker wrote another phone for her.
 *
 * @param  array<string, mixed>  $overrides
 */
function acceptedQuote(array $overrides = [], ?User $worker = null): Quote
{
    return Quote::factory()->for($worker ?? plumberWhoCharges(), 'worker')->accepted()->create([
        'client_name' => 'María López',
        'client_phone' => '3311112222',
        ...$overrides,
    ]);
}

/**
 * An HTTP error from Pey on a request that creates a charge.
 *
 * @param  class-string<ApiException>  $class
 */
function chargeHttpError(string $class, int $status): Throwable
{
    return $class::fromResponse('POST', '/codi/pn', $status, new ApiError('SOME_PEY_ERROR', 'What Pey said about 3398765432.', 'req_123'));
}

/**
 * The connection broke after the request left: Pey may have processed it.
 */
function chargeNetworkError(): Throwable
{
    return NetworkException::create('POST', '/codi/pn', true, 'RuntimeException', 'Connection timed out');
}

/**
 * The charges of a quote, oldest first.
 *
 * @return list<Payment>
 */
function chargesOf(Quote $quote): array
{
    return array_values($quote->payments()->get()->all());
}

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-12-04 10:00:00', 'America/Mexico_City'));
    Pey::fake();
});

describe('asking for the deposit', function (): void {
    it('sends a notification to the phone the client accepted with, when they are on a phone', function (): void {
        $quote = acceptedQuote();

        $this->withHeader('User-Agent', PHONE_BROWSER)
            ->post("/q/{$quote->token}/pagos")
            ->assertRedirect("/q/{$quote->token}#pago")
            ->assertSessionHasNoErrors();

        $calls = peyFakeFor($quote->worker)->recordedCalls();
        $request = $calls[0]->arguments[0];
        [$payment] = chargesOf($quote);

        expect($calls)->toHaveCount(1)
            ->and($calls[0]->method)->toBe('codi.createPushNotification')
            ->and($request)->toBeInstanceOf(CreatePushNotificationRequest::class)
            ->and($request->amount->centavos())->toBe(75000)
            ->and($request->phoneNumber)->toBe('3398765432')
            ->and($request->expiration)->toBe(360)
            ->and($request->concept)->toBe('Anticipo: Reparacion de fuga en bano')
            ->and($request->metadata)->toBe(['jale_payment' => $payment->ulid])
            ->and($request->bankAccountId)->toBeNull();

        expect($payment->kind)->toBe(PaymentKind::Deposit)
            ->and($payment->method)->toBe(PaymentMethod::Push)
            ->and($payment->attempt)->toBe(1)
            ->and($payment->amount_centavos)->toBe(75000)
            ->and($payment->status)->toBe(PaymentStatus::Pending)
            ->and($payment->phase())->toBe(PaymentPhase::Waiting)
            ->and($payment->pey_transaction_id)->not->toBeNull()
            ->and($payment->pey_codi_id)->not->toBeNull()
            ->and($payment->sent_at->toIso8601String())->toBe('2026-12-04T16:00:00+00:00')
            ->and($payment->expires_at->toIso8601String())->toBe('2026-12-04T16:06:00+00:00')
            ->and($payment->paid_at)->toBeNull()
            // Asking for a charge is not paying: the quote stays where it was.
            ->and($quote->refresh()->status)->toBe(QuoteStatus::Accepted);
    });

    it('shows the client where the charge went, with the phone masked and a countdown', function (): void {
        $quote = acceptedQuote();

        $html = $this->followingRedirects()
            ->post("/q/{$quote->token}/pagos", ['method' => 'push'])
            ->assertOk()
            ->assertSeeText('Paga el anticipo')
            ->assertSeeText('$750.00')
            ->assertSeeText('Notificación al celular')
            ->assertSeeText('Enviamos el cobro al celular 33 •••• ••32.')
            ->assertSeeText('Tiempo para pagar:')
            ->assertSeeText('6:00')
            ->assertSeeText('Paga una sola vez.')
            ->assertSee('x-data="paymentStatus"', false)
            ->assertSee('data-url="'.url("/q/{$quote->token}/pago").'"', false)
            ->assertSee('x-data="countdown" data-seconds="360"', false)
            ->assertHeader('Cache-Control', 'no-store, private')
            ->getContent();

        // The only script is ours, and only because a charge is waiting.
        expect($html)->toMatch('#<script type="module" src="[^"]*/build/assets/public-[\w-]+\.js"#')
            ->not->toContain('3398765432')
            ->not->toContain('3311112222');
    });

    it('shows a QR code when the client is on a computer', function (): void {
        $quote = acceptedQuote();

        $this->withHeader('User-Agent', COMPUTER_BROWSER)->post("/q/{$quote->token}/pagos")->assertRedirect();

        $calls = peyFakeFor($quote->worker)->recordedCalls();
        $request = $calls[0]->arguments[0];
        [$payment] = chargesOf($quote);

        expect($calls)->toHaveCount(1)
            ->and($calls[0]->method)->toBe('codi.createQr')
            ->and($request)->toBeInstanceOf(CreateQrRequest::class)
            ->and($request->amount->centavos())->toBe(75000)
            ->and($request->expiration)->toBe(360)
            ->and($request->generateImage)->toBeFalse()
            ->and($request->bankAccountId)->toBeNull()
            ->and($payment->method)->toBe(PaymentMethod::Qr)
            ->and($payment->pey_qr_id)->not->toBeNull()
            ->and($payment->qr_string)->toContain($payment->pey_qr_id)
            ->and($payment->pey_transaction_id)->toBeNull()
            ->and($payment->expires_at->toIso8601String())->toBe('2026-12-04T16:06:00+00:00');

        // The image is drawn here, as an address the policy allows: no markup
        // from anyone else and nothing loaded from another site.
        $html = $this->get("/q/{$quote->token}")
            ->assertOk()
            ->assertSeeText('Escanéalo con la app de tu banco, en la opción de CoDi.')
            ->assertSee('alt="Código QR de CoDi para pagar $750.00"', false)
            ->getContent();

        preg_match('#<img\s+src="data:image/svg\+xml;base64,([A-Za-z0-9+/=]+)"#', (string) $html, $image);

        expect(base64_decode($image[1] ?? '', true))->toStartWith('<?xml')->toContain('<svg')->not->toContain('<script');
    });

    it('creates a payment link when the client chooses one', function (): void {
        $quote = acceptedQuote();

        $this->post("/q/{$quote->token}/pagos", ['method' => 'link'])->assertRedirect();

        $calls = peyFakeFor($quote->worker)->recordedCalls();
        $request = $calls[0]->arguments[0];
        [$payment] = chargesOf($quote);

        expect($calls)->toHaveCount(1)
            ->and($calls[0]->method)->toBe('paymentLinks.create')
            ->and($request)->toBeInstanceOf(CreatePaymentLinkRequest::class)
            ->and($request->amount->centavos())->toBe(75000)
            // Pey sends the client back to the quote, and only takes https.
            ->and($request->successUrl)->toBe(Str::replaceStart('http://', 'https://', url("/q/{$quote->token}")))
            ->and($request->backUrl)->toBe($request->successUrl)
            ->and($request->hasTip)->toBeFalse()
            ->and($request->clientReferenceId)->toBe('jale-payment-'.$payment->ulid)
            ->and($payment->method)->toBe(PaymentMethod::Link)
            ->and($payment->pey_payment_link_id)->not->toBeNull()
            ->and($payment->link_url)->toStartWith('https://')
            // The page offers a link for half an hour.
            ->and($payment->expires_at->toIso8601String())->toBe('2026-12-04T16:30:00+00:00');

        $this->get("/q/{$quote->token}")
            ->assertOk()
            ->assertSeeText('Abrir la página de pago')
            ->assertSee('href="'.e($payment->link_url).'" rel="noopener noreferrer"', false)
            ->assertSeeText('30:00');
    });

    it('charges the exact centavos of the quote', function (string $state, array $amounts, string $kind, int $centavos): void {
        $quote = Quote::factory()->for(plumberWhoCharges(), 'worker')->{$state}()->create($amounts);

        $this->post("/q/{$quote->token}/pagos", ['method' => 'qr'])->assertRedirect();

        [$payment] = chargesOf($quote);
        $request = peyFakeFor($quote->worker)->callsTo('codi.createQr')[0]->arguments[0];

        expect($payment->amount_centavos)->toBe($centavos)
            ->and($payment->kind->value)->toBe($kind)
            ->and($request->amount->centavos())->toBe($centavos)
            ->and($request->amount->toDecimalString())->toBe(number_format($centavos / 100, 2, '.', ''));
    })->with([
        'a deposit with centavos' => ['accepted', ['total_centavos' => 1_000_01, 'deposit_centavos' => 333_34, 'balance_centavos' => 666_67], 'deposit', 333_34],
        'a deposit of one centavo' => ['accepted', ['total_centavos' => 2, 'deposit_centavos' => 1, 'balance_centavos' => 1], 'deposit', 1],
        'the balance, once it is asked for' => ['balanceRequested', ['total_centavos' => 1_000_01, 'deposit_centavos' => 333_34, 'balance_centavos' => 666_67], 'balance', 666_67],
    ]);

    it('takes the amount, the phone and the account from the database, whatever the request says', function (): void {
        $quote = acceptedQuote();

        $this->post("/q/{$quote->token}/pagos", [
            'method' => 'push',
            'amount' => '1.00',
            'amount_centavos' => '100',
            'phone' => '5500000000',
            'phoneNumber' => '5500000000',
            'bankAccountId' => (string) Str::ulid(),
            'bank_account_id' => (string) Str::ulid(),
            'clabe' => PeyConnectionFactory::CLABE,
            'kind' => 'balance',
        ])->assertRedirect();

        $request = peyFakeFor($quote->worker)->callsTo('codi.createPushNotification')[0]->arguments[0];
        [$payment] = chargesOf($quote);

        expect($request->bankAccountId)->toBeNull()
            ->and($request->phoneNumber)->toBe('3398765432')
            ->and($request->amount->centavos())->toBe(75000)
            ->and($payment->kind)->toBe(PaymentKind::Deposit)
            ->and($payment->amount_centavos)->toBe(75000);
    });

    it('charges with the key of the quote\'s worker and nobody else\'s', function (): void {
        $juan = plumberWhoCharges();
        $ana = User::factory()->create();
        PeyConnection::factory()->for($ana, 'worker')->create();
        $quote = acceptedQuote(worker: $juan);

        $this->post("/q/{$quote->token}/pagos", ['method' => 'qr'])->assertRedirect();

        expect(peyFakeFor($juan)->recordedCalls())->toHaveCount(1)
            ->and(peyFakeFor($ana)->recordedCalls())->toBe([])
            ->and(Pey::recordedCalls())->toBe([]);
    });

    it('writes the request in the quote\'s timeline, without the phone', function (): void {
        $quote = acceptedQuote();

        $this->post("/q/{$quote->token}/pagos", ['method' => 'push']);

        [$payment] = chargesOf($quote);
        $event = $quote->events()->where('type', QuoteEventType::PaymentRequested)->sole();

        expect($event->meta)->toBe(['payment' => $payment->ulid, 'kind' => 'deposit', 'method' => 'push'])
            ->and($event->detail())->toBe('Anticipo · Notificación al celular');
    });

    it('offers the three ways to pay before a charge exists, and loads no script', function (string $agent, string $preselected): void {
        $quote = acceptedQuote();

        $html = (string) $this->withHeader('User-Agent', $agent)
            ->get("/q/{$quote->token}")
            ->assertOk()
            ->assertSeeText('Paga el anticipo')
            ->assertSeeText('¿Cómo quieres pagar?')
            ->assertSeeText('Te llega al 33 •••• ••32 y lo autorizas en la app de tu banco.')
            ->assertSeeText('Código QR')
            ->assertSeeText('Enlace de pago')
            ->assertSeeText('Pagar $750.00')
            ->assertDontSee('<script', false)
            ->assertDontSee('x-data', false)
            ->getContent();

        expect($html)->toMatch('/value="'.$preselected.'"\s+autocomplete="off"\s+checked/')
            ->and(substr_count($html, ' checked'))->toBe(1)
            ->and(peyFakeFor($quote->worker)->recordedCalls())->toBe([]);
    })->with([
        'on a phone, the notification' => [PHONE_BROWSER, 'push'],
        'on a computer, the QR code' => [COMPUTER_BROWSER, 'qr'],
    ]);
});

describe('never charging twice', function (): void {
    it('answers a repeated request with the charge that exists, and sends nothing', function (): void {
        $quote = acceptedQuote();

        foreach (range(1, 3) as $tap) {
            $this->post("/q/{$quote->token}/pagos", ['method' => 'push'])->assertRedirect("/q/{$quote->token}#pago");
        }

        expect(chargesOf($quote))->toHaveCount(1)
            ->and(peyFakeFor($quote->worker)->recordedCalls())->toHaveCount(1)
            ->and(timelineCount($quote, QuoteEventType::PaymentRequested))->toBe(1);
    });

    it('lets the client switch to another way of paying, once each', function (): void {
        $quote = acceptedQuote();

        $this->post("/q/{$quote->token}/pagos", ['method' => 'push']);
        $this->post("/q/{$quote->token}/pagos", ['method' => 'qr']);
        // Asking for the first one again finds it: still waiting.
        $this->post("/q/{$quote->token}/pagos", ['method' => 'push']);
        $this->post("/q/{$quote->token}/pagos", ['method' => 'qr']);

        $charges = chargesOf($quote);
        $fake = peyFakeFor($quote->worker);

        expect($charges)->toHaveCount(2)
            ->and([$charges[0]->method, $charges[0]->attempt])->toBe([PaymentMethod::Push, 1])
            ->and([$charges[1]->method, $charges[1]->attempt])->toBe([PaymentMethod::Qr, 2])
            ->and($fake->recordedCalls())->toHaveCount(2)
            ->and($fake->callsTo('codi.createPushNotification'))->toHaveCount(1)
            ->and($fake->callsTo('codi.createQr'))->toHaveCount(1);

        // Both are on the page, and only the way not used yet is offered.
        $html = (string) $this->get("/q/{$quote->token}")
            ->assertOk()
            ->assertSeeText('Enviamos el cobro al celular 33 •••• ••32.')
            ->assertSeeText('Escanéalo con la app de tu banco')
            ->assertSeeText('Paga una sola vez.')
            ->assertSeeText('¿No puedes pagar así? Prueba de otra forma:')
            ->getContent();

        expect(substr_count($html, 'name="method"'))->toBe(1)
            ->and($html)->toContain('name="method" value="link"');
    });

    it('keeps a charge pending, and asks for nothing new, when Pey gives no answer', function (Closure $error): void {
        captureLogs();
        $quote = acceptedQuote();
        peyFakeFor($quote->worker)->failNextAfterProcessing($error());

        $this->post("/q/{$quote->token}/pagos", ['method' => 'push'])->assertRedirect("/q/{$quote->token}#pago");

        [$payment] = chargesOf($quote);

        expect($payment->status)->toBe(PaymentStatus::Pending)
            ->and($payment->outcome_unknown)->toBeTrue()
            ->and($payment->phase())->toBe(PaymentPhase::Unknown)
            ->and($payment->sent_at)->toBeNull()
            ->and($payment->pey_transaction_id)->toBeNull()
            ->and(timelineCount($quote, QuoteEventType::PaymentUnconfirmed))->toBe(1);

        // Not again with the same way, not with another one, not later.
        $this->post("/q/{$quote->token}/pagos", ['method' => 'push'])->assertRedirect();
        $this->post("/q/{$quote->token}/pagos", ['method' => 'qr'])->assertRedirect();
        $this->travel(2)->hours();
        $this->post("/q/{$quote->token}/pagos", ['method' => 'link'])->assertRedirect();

        expect(chargesOf($quote))->toHaveCount(1)
            ->and(peyFakeFor($quote->worker)->recordedCalls())->toHaveCount(1);

        $this->get("/q/{$quote->token}")
            ->assertOk()
            ->assertSeeText('No pudimos confirmar si tu cobro se creó.')
            ->assertSeeText('todavía no se puede pedir otro')
            ->assertDontSeeText('¿Cómo quieres pagar?')
            ->assertDontSee('<form', false);

        expect(capturedLogs())
            ->toContain('A charge was sent to Pey and its outcome is unknown.')
            ->toContain($payment->ulid)
            ->not->toContain('3398765432');
    })->with([
        'a connection that broke' => [fn (): Throwable => chargeNetworkError()],
        'a server error' => [fn (): Throwable => chargeHttpError(ServerException::class, 500)],
        'a conflict' => [fn (): Throwable => chargeHttpError(ConflictException::class, 409)],
        'too many requests' => [fn (): Throwable => chargeHttpError(RateLimitedException::class, 429)],
        'a failure nobody expected' => [fn (): Throwable => new RuntimeException('Something nobody expected.')],
    ]);

    it('asks for nothing while a charge is being sent', function (): void {
        $quote = acceptedQuote();
        Payment::factory()->for($quote)->sending()->create();

        $this->post("/q/{$quote->token}/pagos", ['method' => 'qr'])->assertRedirect();

        expect(chargesOf($quote))->toHaveCount(1)
            ->and(peyFakeFor($quote->worker)->recordedCalls())->toBe([]);

        $this->get("/q/{$quote->token}")
            ->assertSeeText('Estamos creando tu cobro. Esta página se actualiza sola.')
            ->assertSee('x-data="paymentStatus"', false)
            ->assertDontSee('<form', false);
    });

    it('takes a charge that never finished sending for one whose outcome is unknown', function (): void {
        $quote = acceptedQuote();
        $payment = Payment::factory()->for($quote)->sending()->create();

        $this->travel(119)->seconds();
        expect($payment->phase())->toBe(PaymentPhase::Sending);

        $this->travel(1)->seconds();
        expect($payment->phase())->toBe(PaymentPhase::Unknown);

        $this->post("/q/{$quote->token}/pagos", ['method' => 'qr'])->assertRedirect();

        expect(chargesOf($quote))->toHaveCount(1)
            ->and(peyFakeFor($quote->worker)->recordedCalls())->toBe([]);
    });

    it('never sends the same charge a second time', function (): void {
        $quote = acceptedQuote();
        $this->post("/q/{$quote->token}/pagos", ['method' => 'push']);
        [$sent] = chargesOf($quote);

        // A repeated job, a second process, a retry by hand.
        $again = app(SendPaymentToPey::class)->handle($sent);
        $stuck = app(SendPaymentToPey::class)->handle(Payment::factory()->for($quote)->sending()->create(['attempt' => 2]));

        expect($again->pey_transaction_id)->toBe($sent->pey_transaction_id)
            ->and($stuck->sent_at)->toBeNull()
            ->and(peyFakeFor($quote->worker)->recordedCalls())->toHaveCount(1);
    });

    it('never sends a charge that already failed or was paid', function (string $state): void {
        $quote = acceptedQuote();
        $payment = Payment::factory()->for($quote)->{$state}()->create(['send_started_at' => null, 'sent_at' => null]);

        app(SendPaymentToPey::class)->handle($payment);

        expect(peyFakeFor($quote->worker)->recordedCalls())->toBe([]);
    })->with(['failed', 'paid', 'amountMismatch']);

    it('has one row for each attempt of a quote, by a unique key', function (): void {
        $quote = acceptedQuote();
        Payment::factory()->for($quote)->create(['attempt' => 1]);

        expect(fn () => Payment::factory()->for($quote)->qr()->create(['attempt' => 1]))
            ->toThrow(UniqueConstraintViolationException::class);
    });

    it('lets the client ask again once the time to pay has passed', function (): void {
        $quote = acceptedQuote();
        $this->post("/q/{$quote->token}/pagos", ['method' => 'push']);

        $this->travel(361)->seconds();

        $this->get("/q/{$quote->token}")
            ->assertSeeText('El cobro anterior venció sin pagarse. Pide otro cuando estés listo.')
            ->assertSeeText('¿Cómo quieres pagar?')
            ->assertDontSee('<script', false);

        $this->post("/q/{$quote->token}/pagos", ['method' => 'push']);

        $charges = chargesOf($quote);

        expect($charges)->toHaveCount(2)
            ->and($charges[0]->phase())->toBe(PaymentPhase::Lapsed)
            // Nothing has checked with Pey that nobody paid it: it is not "expired" yet.
            ->and($charges[0]->status)->toBe(PaymentStatus::Pending)
            ->and($charges[1]->attempt)->toBe(2)
            ->and($charges[1]->phase())->toBe(PaymentPhase::Waiting)
            ->and(peyFakeFor($quote->worker)->recordedCalls())->toHaveCount(2);
    });

    it('stops after ten charges of one kind', function (): void {
        $quote = acceptedQuote();

        foreach (range(1, 10) as $attempt) {
            Payment::factory()->for($quote)->failed()->create(['attempt' => $attempt]);
        }

        $this->post("/q/{$quote->token}/pagos", ['method' => 'push'])
            ->assertRedirect("/q/{$quote->token}#pago")
            ->assertSessionHas('payment-error', 'Se pidieron demasiados cobros para esta cotización. Escríbele a Juan Pérez para resolverlo.');

        expect(chargesOf($quote))->toHaveCount(10)
            ->and(peyFakeFor($quote->worker)->recordedCalls())->toBe([]);
    });

    it('asks for nothing when Pey reported money on a charge of this quote', function (string $state): void {
        $quote = acceptedQuote();
        Payment::factory()->for($quote)->{$state}()->create();

        $this->post("/q/{$quote->token}/pagos", ['method' => 'qr'])
            ->assertSessionHas('payment-error', 'Hay un pago de esta cotización por revisar. Escríbele a Juan Pérez antes de pagar otra vez.');

        $this->get("/q/{$quote->token}")
            ->assertSeeText('Hay un pago de esta cotización por revisar.')
            ->assertDontSee('<form', false)
            ->assertDontSee('<script', false);

        expect(chargesOf($quote))->toHaveCount(1)
            ->and(peyFakeFor($quote->worker)->recordedCalls())->toBe([]);
    })->with(['amountMismatch', 'paid']);
});

describe('a charge Pey does not take', function (): void {
    it('fails at once when the request is not valid, and the client can try another way', function (): void {
        captureLogs();
        $quote = acceptedQuote();
        peyFakeFor($quote->worker)->failNext(ValidationException::fromApiResponse('POST', '/codi/pn', new ApiError('INVALID_PHONE', 'The phone 3398765432 has no CoDi.', 'req_123')));

        $this->post("/q/{$quote->token}/pagos", ['method' => 'push'])->assertRedirect("/q/{$quote->token}#pago");

        [$payment] = chargesOf($quote);
        $event = $quote->events()->where('type', QuoteEventType::PaymentFailed)->sole();

        expect($payment->status)->toBe(PaymentStatus::Failed)
            ->and($payment->failure)->toBe(PaymentFailure::Refused)
            ->and($payment->outcome_unknown)->toBeFalse()
            ->and($event->meta)->toBe(['payment' => $payment->ulid, 'kind' => 'deposit', 'method' => 'push', 'reason' => 'refused']);

        // What Pey said stays out of the page and the log.
        $html = $this->get("/q/{$quote->token}")
            ->assertOk()
            ->assertSeeText('No se pudo crear el cobro. Revisa que tu celular tenga CoDi activo en la app de tu banco, o prueba con otra forma de pago.')
            ->assertSeeText('¿Cómo quieres pagar?')
            ->getContent();

        expect($html.capturedLogs())->not->toContain('has no CoDi')->not->toContain('3398765432')
            ->and(capturedLogs())->toContain('A charge was not created')->toContain('INVALID_PHONE');

        $this->post("/q/{$quote->token}/pagos", ['method' => 'qr']);

        $charges = chargesOf($quote);

        expect($charges)->toHaveCount(2)
            ->and($charges[1]->attempt)->toBe(2)
            ->and($charges[1]->phase())->toBe(PaymentPhase::Waiting)
            ->and(peyFakeFor($quote->worker)->callsTo('codi.createQr'))->toHaveCount(1);
    });

    it('fails without sending when the client has no valid phone', function (): void {
        $quote = acceptedQuote(['accepted_phone' => '12345']);

        $this->post("/q/{$quote->token}/pagos", ['method' => 'push'])->assertRedirect();

        [$payment] = chargesOf($quote);

        expect($payment->status)->toBe(PaymentStatus::Failed)
            ->and($payment->failure)->toBe(PaymentFailure::Refused)
            ->and(peyFakeFor($quote->worker)->recordedCalls())->toBe([]);
    });

    it('marks the worker\'s account when Pey no longer accepts their key', function (string $class, int $status): void {
        $quote = acceptedQuote();
        peyFakeFor($quote->worker)->failNext(chargeHttpError($class, $status));

        $this->post("/q/{$quote->token}/pagos", ['method' => 'push'])->assertRedirect();

        [$payment] = chargesOf($quote);

        expect($payment->status)->toBe(PaymentStatus::Failed)
            ->and($payment->failure)->toBe(PaymentFailure::KeyRejected)
            ->and($quote->worker->peyConnection->refresh()->status)->toBe(PeyConnectionStatus::Rejected);

        $this->get("/q/{$quote->token}")
            ->assertSeeText('No se pudo crear el cobro: la cuenta de cobro necesita atención.')
            ->assertSeeText('Juan Pérez todavía no puede recibir pagos con CoDi aquí. Avísale.')
            ->assertDontSee('<form', false);

        // Nothing more goes to Pey with that key.
        $this->post("/q/{$quote->token}/pagos", ['method' => 'qr'])
            ->assertSessionHas('payment-error', 'Juan Pérez todavía no puede recibir pagos con CoDi aquí. Avísale.');

        expect(chargesOf($quote))->toHaveCount(1)
            ->and(peyFakeFor($quote->worker)->recordedCalls())->toHaveCount(1);

        $this->actingAs($quote->worker)
            ->get("/quotes/{$quote->token}")
            ->assertSeeText('Aviso: ahora no puedes cobrar con CoDi, así que tu cliente no puede pagar.')
            ->assertSeeText('Un cobro no se pudo crear');
    })->with([
        'unauthorized' => [AuthenticationException::class, 401],
        'forbidden' => [ForbiddenException::class, 403],
    ]);
});

describe('when there is nothing to pay', function (): void {
    it('creates no charge for a quote that is not waiting for money', function (Closure $quote): void {
        $quote = $quote();

        $this->post("/q/{$quote->token}/pagos", ['method' => 'push'])
            ->assertRedirect("/q/{$quote->token}#pago")
            ->assertSessionHas('payment-error', 'Por ahora no hay nada que pagar en esta cotización.');

        $this->get("/q/{$quote->token}")->assertOk()->assertDontSeeText('¿Cómo quieres pagar?');

        expect(Payment::query()->count())->toBe(0)
            ->and(peyFakeFor($quote->worker)->recordedCalls())->toBe([]);
    })->with([
        'not accepted yet' => [fn (): Quote => Quote::factory()->for(plumberWhoCharges(), 'worker')->sent()->create()],
        'deposit paid, balance not asked for' => [fn (): Quote => Quote::factory()->for(plumberWhoCharges(), 'worker')->depositPaid()->create()],
        'cancelled' => [fn (): Quote => Quote::factory()->for(plumberWhoCharges(), 'worker')->cancelled()->create()],
        'paid' => [fn (): Quote => Quote::factory()->for(plumberWhoCharges(), 'worker')->accepted()->create(['status' => QuoteStatus::Paid])],
        'a deposit of nothing' => [fn (): Quote => acceptedQuote(['deposit_centavos' => 0])],
    ]);

    it('creates no charge when the worker has no Pey account, and says so', function (Closure $worker): void {
        $quote = acceptedQuote(worker: $worker());

        $this->get("/q/{$quote->token}")
            ->assertSeeText('Paga el anticipo')
            ->assertSeeText('Juan Pérez todavía no puede recibir pagos con CoDi aquí. Avísale.')
            ->assertDontSee('<form', false);

        $this->post("/q/{$quote->token}/pagos", ['method' => 'push'])
            ->assertSessionHas('payment-error', 'Juan Pérez todavía no puede recibir pagos con CoDi aquí. Avísale.');

        expect(Payment::query()->count())->toBe(0)
            ->and(peyFakeFor($quote->worker)->recordedCalls())->toBe([]);
    })->with([
        'never connected' => [fn (): User => plumber()],
        'a key Pey rejected' => [function (): User {
            $worker = plumber();
            PeyConnection::factory()->for($worker, 'worker')->rejected()->create();

            return $worker;
        }],
    ]);
});

describe('the public routes', function (): void {
    it('answers 404 for an unknown token and for a draft', function (string $method, string $uri, Closure $token): void {
        $this->{$method}(str_replace('{token}', $token(), $uri))->assertNotFound();

        expect(Payment::query()->count())->toBe(0);
    })->with([
        ['post', '/q/{token}/pagos'],
        ['get', '/q/{token}/pago'],
    ])->with([
        'an unknown token' => [fn (): string => strtolower((string) Str::ulid())],
        'a draft' => [fn (): string => Quote::factory()->for(plumberWhoCharges(), 'worker')->create()->token],
    ]);

    it('says in Spanish that a way of paying is not valid', function (): void {
        $quote = acceptedQuote();

        $this->post("/q/{$quote->token}/pagos", ['method' => 'cash'])
            ->assertRedirect("/q/{$quote->token}#pago")
            ->assertSessionHasErrors(['method' => 'El valor elegido para la forma de pago no es válido.']);

        expect(Payment::query()->count())->toBe(0);
    });

    it('limits how often one address can ask for a charge', function (): void {
        $quote = acceptedQuote();

        foreach (range(1, 6) as $attempt) {
            $this->post("/q/{$quote->token}/pagos", ['method' => 'push'])->assertRedirect();
        }

        $this->post("/q/{$quote->token}/pagos", ['method' => 'qr'])->assertTooManyRequests();

        expect(chargesOf($quote))->toHaveCount(1);
    });

    it('limits how often one address can ask whether anything changed', function (): void {
        $quote = acceptedQuote();

        foreach (range(1, 90) as $attempt) {
            $this->getJson("/q/{$quote->token}/pago")->assertOk();
        }

        $this->getJson("/q/{$quote->token}/pago")->assertTooManyRequests();
    });
});

describe('asking whether anything changed', function (): void {
    it('answers a fingerprint of the state and nothing about the quote', function (): void {
        $quote = acceptedQuote();

        $before = $this->getJson("/q/{$quote->token}/pago")
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonStructure(['state', 'open'])
            ->assertJsonCount(2)
            ->assertJson(['open' => false])
            ->json('state');

        $this->post("/q/{$quote->token}/pagos", ['method' => 'push']);

        $waiting = $this->getJson("/q/{$quote->token}/pago")->assertJson(['open' => true])->json('state');

        expect($waiting)->toMatch('/^[0-9a-f]{16}$/')->not->toBe($before)
            // The page was drawn with the same fingerprint, so it does not reload.
            ->and($this->get("/q/{$quote->token}")->getContent())->toContain('data-state="'.$waiting.'"')
            ->and($this->getJson("/q/{$quote->token}/pago")->json('state'))->toBe($waiting);

        // The time to pay passes: the state changes and nothing is open.
        $this->travel(361)->seconds();

        $lapsed = $this->getJson("/q/{$quote->token}/pago")->assertJson(['open' => false])->json('state');

        expect($lapsed)->not->toBe($waiting)->not->toBe($before);
    });

    it('changes for the worker when the client opens the quote or asks for a charge', function (): void {
        $worker = plumberWhoCharges();
        $quote = Quote::factory()->for($worker, 'worker')->sent()->create();

        $sent = $this->actingAs($worker)->getJson("/quotes/{$quote->token}/status")
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(2)
            ->assertJson(['open' => true])
            ->json('state');

        $this->actingAs($worker)->get("/quotes/{$quote->token}")
            ->assertSee('x-data="paymentStatus"', false)
            ->assertSee('data-url="'.url("/quotes/{$quote->token}/status").'"', false)
            ->assertSee('data-state="'.$sent.'"', false);

        $quote->forceFill(['viewed_at' => now()])->save();
        $viewed = $this->actingAs($worker)->getJson("/quotes/{$quote->token}/status")->json('state');

        $quote->forceFill(['status' => QuoteStatus::Accepted, 'accepted_phone' => '3398765432'])->save();
        $accepted = $this->actingAs($worker)->getJson("/quotes/{$quote->token}/status")->json('state');

        Payment::factory()->for($quote)->create();
        $charged = $this->actingAs($worker)->getJson("/quotes/{$quote->token}/status")->json('state');

        expect(array_unique([$sent, $viewed, $accepted, $charged]))->toHaveCount(4);
    });

    it('tells the worker\'s page to stop asking when the next step is theirs, or there is none', function (string $state): void {
        $worker = plumberWhoCharges();
        $quote = Quote::factory()->for($worker, 'worker')->{$state}()->create();

        $this->actingAs($worker)->getJson("/quotes/{$quote->token}/status")->assertJson(['open' => false]);
        $this->actingAs($worker)->get("/quotes/{$quote->token}")->assertOk()->assertDontSee('x-data="paymentStatus"', false);
    })->with(['depositPaid', 'cancelled']);
});

describe('the worker\'s quote page', function (): void {
    it('lists the charges with what is happening to each', function (): void {
        $quote = acceptedQuote();
        Payment::factory()->for($quote)->failed()->create(['attempt' => 1]);
        Payment::factory()->for($quote)->qr()->lapsed()->create(['attempt' => 2]);
        Payment::factory()->for($quote)->outcomeUnknown()->create(['attempt' => 3]);

        $html = $this->actingAs($quote->worker)
            ->get("/quotes/{$quote->token}")
            ->assertOk()
            ->assertSeeText('Cobros')
            ->assertSeeText('Tu cliente paga el anticipo de $750.00 desde su enlace.')
            ->assertSeeText('Anticipo · $750.00')
            ->assertSeeText('Notificación al celular')
            ->assertSeeText('Código QR')
            ->assertSeeText('No se pudo crear')
            ->assertSeeText('Venció')
            ->assertSeeText('Sin confirmar')
            ->assertSeeText('Pey no respondió cuando se pidió este cobro, así que puede existir o no.')
            ->getContent();

        expect($html)->not->toContain('3398765432')->not->toContain(PeyConnectionFactory::CLABE);
    });

    it('shows a waiting charge and what the client asked, in the timeline', function (): void {
        $quote = acceptedQuote();
        $this->post("/q/{$quote->token}/pagos", ['method' => 'qr']);

        $this->actingAs($quote->worker)
            ->get("/quotes/{$quote->token}")
            ->assertSeeText('Esperando el pago')
            ->assertSeeText('Tu cliente pidió un cobro')
            ->assertSeeText('Anticipo · Código QR');
    });

    it('does not cancel a quote while the client can still pay a charge', function (): void {
        $quote = acceptedQuote();
        $this->post("/q/{$quote->token}/pagos", ['method' => 'push']);

        $this->actingAs($quote->worker)
            ->post("/quotes/{$quote->token}/cancel")
            ->assertRedirect("/quotes/{$quote->token}")
            ->assertSessionHas('error', 'Tu cliente tiene un cobro en curso. Espera a que lo pague o a que venza para cancelar.');

        expect($quote->refresh()->status)->toBe(QuoteStatus::Accepted);

        $this->travel(361)->seconds();

        $this->actingAs($quote->worker)->post("/quotes/{$quote->token}/cancel")->assertSessionHas('status', 'quote-cancelled');

        expect($quote->refresh()->status)->toBe(QuoteStatus::Cancelled);
    });

    it('does not cancel a quote whose charge may exist', function (): void {
        $quote = acceptedQuote();
        Payment::factory()->for($quote)->outcomeUnknown()->create();
        $this->travel(1)->days();

        $this->actingAs($quote->worker)
            ->post("/quotes/{$quote->token}/cancel")
            ->assertSessionHas('error', 'Tu cliente tiene un cobro en curso. Espera a que lo pague o a que venza para cancelar.');

        expect($quote->refresh()->status)->toBe(QuoteStatus::Accepted);
    });
});

describe('asking for the balance', function (): void {
    it('lets the client pay the balance and opens WhatsApp with the link', function (): void {
        $quote = Quote::factory()->for(plumberWhoCharges(), 'worker')->depositPaid()->create([
            'title' => 'Instalación de boiler',
            'client_phone' => '3311112222',
        ]);

        $this->actingAs($quote->worker)
            ->get("/quotes/{$quote->token}")
            ->assertSeeText('El anticipo está pagado. Cuando termines el trabajo, pide el saldo de $750.00.')
            ->assertSeeText('Pedir el saldo por WhatsApp');

        $message = 'Hola María López, ya quedó el trabajo de "Instalación de boiler". El saldo es de $750.00. Págalo con CoDi aquí: '.url("/q/{$quote->token}");

        // To the phone the client accepted with, not the one the worker wrote.
        $this->actingAs($quote->worker)
            ->post("/quotes/{$quote->token}/request-balance")
            ->assertRedirect('https://wa.me/523398765432?text='.rawurlencode($message));

        expect($quote->refresh()->status)->toBe(QuoteStatus::BalanceRequested)
            ->and(timelineCount($quote, QuoteEventType::BalanceRequested))->toBe(1)
            ->and(Payment::query()->count())->toBe(0)
            ->and(peyFakeFor($quote->worker)->recordedCalls())->toBe([]);

        $this->get("/q/{$quote->token}")
            ->assertSeeText('Paga el saldo')
            ->assertSeeText('Pagar $750.00');
    });

    it('changes nothing the second time, and opens WhatsApp again', function (): void {
        $quote = Quote::factory()->for(plumberWhoCharges(), 'worker')->balanceRequested()->create();

        $this->actingAs($quote->worker)
            ->get("/quotes/{$quote->token}")
            ->assertSeeText('Pediste el saldo de $750.00.')
            ->assertSeeText('Enviar otra vez por WhatsApp');

        $response = $this->actingAs($quote->worker)->post("/quotes/{$quote->token}/request-balance");

        expect($response->headers->get('Location'))->toStartWith('https://wa.me/523398765432?text=')
            ->and($quote->refresh()->status)->toBe(QuoteStatus::BalanceRequested)
            ->and(timelineCount($quote, QuoteEventType::BalanceRequested))->toBe(0);
    });

    it('waits for the deposit', function (string $state): void {
        $quote = Quote::factory()->for(plumberWhoCharges(), 'worker')->{$state}()->create();
        $status = $quote->status;

        $this->actingAs($quote->worker)
            ->post("/quotes/{$quote->token}/request-balance")
            ->assertRedirect("/quotes/{$quote->token}")
            ->assertSessionHas('error', 'Puedes pedir el saldo cuando el anticipo esté pagado.');

        expect($quote->refresh()->status)->toBe($status)
            ->and(timelineCount($quote, QuoteEventType::BalanceRequested))->toBe(0);
    })->with(['sent', 'accepted', 'cancelled']);
});

describe('keeping secrets while charging', function (): void {
    beforeEach(function (): void {
        captureLogs();
        config(['app.debug' => false]);
        ini_set('zend.exception_ignore_args', '0');
        ini_set('zend.exception_string_param_max_len', '15');
    });

    afterEach(function (): void {
        ini_restore('zend.exception_ignore_args');
        ini_restore('zend.exception_string_param_max_len');
    });

    /**
     * Fails when $text holds the worker's key, webhook secret or CLABE, the
     * start of any of them, or the client's phone.
     */
    function expectNoSecretOfACharge(string $text): void
    {
        foreach ([PeyConnectionFactory::apiKey(), PeyConnectionFactory::webhookSecret(), PeyConnectionFactory::CLABE] as $secret) {
            expect($text)->not->toContain($secret)->not->toContain(substr($secret, 0, 15));
        }

        expect($text)->not->toContain('3398765432');
    }

    it('leaks nothing when a charge is created', function (string $method): void {
        $quote = acceptedQuote();

        $responses = [
            $this->post("/q/{$quote->token}/pagos", ['method' => $method])->assertRedirect(),
            $this->get("/q/{$quote->token}")->assertOk(),
            $this->getJson("/q/{$quote->token}/pago")->assertOk(),
            $this->actingAs($quote->worker)->get("/quotes/{$quote->token}")->assertOk(),
            $this->actingAs($quote->worker)->getJson("/quotes/{$quote->token}/status")->assertOk(),
        ];

        expect(peyFakeFor($quote->worker)->recordedCalls())->toHaveCount(1);
        expectNoSecretOfACharge(everythingVisible($responses));
        expectNoSecretOfACharge(serialize($quote->events()->get()->toArray()).serialize(chargesOf($quote)[0]->toArray()));
    })->with(['push', 'qr', 'link']);

    it('leaks nothing when Pey fails, whatever the failure', function (Closure $error): void {
        $quote = acceptedQuote();
        peyFakeFor($quote->worker)->failNext($error());

        $responses = [
            $this->post("/q/{$quote->token}/pagos", ['method' => 'push'])->assertRedirect(),
            $this->get("/q/{$quote->token}")->assertOk(),
            $this->actingAs($quote->worker)->get("/quotes/{$quote->token}")->assertOk(),
        ];

        expect(capturedLogs())->not->toBe('');
        expectNoSecretOfACharge(everythingVisible($responses));
        expect(everythingVisible($responses))->not->toContain('What Pey said');
    })->with([
        'a rejected key' => [fn (): Throwable => chargeHttpError(AuthenticationException::class, 401)],
        'a server error' => [fn (): Throwable => chargeHttpError(ServerException::class, 500)],
        'a connection that broke' => [fn (): Throwable => chargeNetworkError()],
    ]);

    it('leaks nothing in the error page or the logged stack trace when the answer cannot be saved', function (): void {
        $quote = acceptedQuote();
        Payment::updating(function (): never {
            throw new RuntimeException('Something nobody expected.');
        });

        $responses = [$this->post("/q/{$quote->token}/pagos", ['method' => 'push'])->assertStatus(500)];

        // The failure was logged with its stack trace and the arguments of
        // each frame the charge travelled through.
        expect(capturedLogs())
            ->toContain('Something nobody expected.')
            ->toContain('SendPaymentToPey->handle(')
            ->toContain('RequestPayment->handle(')
            ->toContain('[stacktrace]');

        expectNoSecretOfACharge(everythingVisible($responses));

        // Pey has the charge and the row does not say so: nothing new is
        // asked, now or once the wait for an answer is over.
        Payment::flushEventListeners();
        [$payment] = chargesOf($quote);

        expect($payment->phase())->toBe(PaymentPhase::Sending);

        $this->post("/q/{$quote->token}/pagos", ['method' => 'qr'])->assertRedirect();
        $this->travel(10)->minutes();
        $this->post("/q/{$quote->token}/pagos", ['method' => 'qr'])->assertRedirect();

        expect($payment->refresh()->phase())->toBe(PaymentPhase::Unknown)
            ->and(chargesOf($quote))->toHaveCount(1)
            ->and(peyFakeFor($quote->worker)->recordedCalls())->toHaveCount(1);
    });

    it('puts nothing in a job or an event', function (): void {
        Queue::fake();
        $dispatched = [];
        Event::listen('*', function (string $name) use (&$dispatched): void {
            if (str_starts_with($name, 'App\\') || str_starts_with($name, 'Dev1\\')) {
                $dispatched[] = $name;
            }
        });
        $quote = acceptedQuote();

        $this->post("/q/{$quote->token}/pagos", ['method' => 'push'])->assertRedirect();

        Queue::assertNothingPushed();
        expect($dispatched)->toBe([])
            ->and(peyFakeFor($quote->worker)->recordedCalls())->toHaveCount(1);
    });
});

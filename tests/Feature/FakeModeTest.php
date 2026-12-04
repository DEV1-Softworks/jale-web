<?php

declare(strict_types=1);

use App\Console\Commands\DemoSeed;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\PaymentPhase;
use App\Enums\PaymentStatus;
use App\Enums\PeyMode;
use App\Enums\QuoteEventType;
use App\Enums\QuoteStatus;
use App\Models\Payment;
use App\Models\PeyConnection;
use App\Models\Quote;
use App\Models\User;
use App\Pey\Fake\FakePeyAccounts;
use App\Pey\WorkerPey;
use App\Providers\AppServiceProvider;
use Database\Factories\PeyConnectionFactory;
use Dev1\Pey\Exception\ConfigurationException;
use Dev1\Pey\Exception\NotFoundException;
use Dev1\Pey\Laravel\Facades\Pey;
use Dev1\Pey\PeyClientInterface;
use Dev1\Pey\Testing\FakePeyClient;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

// PEY_MODE=fake: the whole app on a made-up Pey that lasts between requests,
// jobs and commands, so the flow can be tried and shown without money.

/**
 * Delivers what the app posts over HTTP to the app itself, as a server
 * listening on its own address would.
 */
function webhooksReachTheApp(): void
{
    Http::fake(static function (Request $request) {
        $headers = ['Content-Type' => 'application/json'];

        foreach (['webhook-id', 'webhook-timestamp', 'webhook-signature'] as $name) {
            $headers[$name] = $request->header($name)[0] ?? '';
        }

        $response = (fn () => $this->call('POST', $request->url(), [], [], [], $this->transformHeadersToServerVars($headers), $request->body()))->call(test());

        return Http::response((string) $response->getContent(), $response->getStatusCode());
    });
}

/**
 * The worker's made-up Pey account, as the app's code reaches it.
 */
function madeUpPey(User $worker): PeyClientInterface
{
    return app(WorkerPey::class)->client($worker->ulid);
}

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-12-04 10:00:00', 'America/Mexico_City'));
    Mail::fake();
    // Never the network, whatever a test gets wrong. In fake mode the app
    // must not even reach this: the tests check it recorded nothing.
    Pey::fake();
    config(['jale.pey_mode' => 'fake']);
    webhooksReachTheApp();
});

describe('the whole flow', function (): void {
    it('pays a charge with the command, and a webhook delivered twice makes one transition', function (PaymentMethod $method): void {
        $quote = acceptedQuote();
        $payment = askToPay($quote, $method);

        expect($payment->peyId())->not->toBeNull()
            ->and($payment->phase())->toBe(PaymentPhase::Waiting);

        $this->artisan('jale:simulate-payment', ['payment' => $payment->ulid, '--twice' => true])
            ->expectsOutputToContain('delivery 1: HTTP 200 {"status":"received"}')
            ->expectsOutputToContain('delivery 2: HTTP 200 {"status":"duplicate"}')
            ->expectsOutputToContain('The charge is now: paid.')
            ->assertSuccessful();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and($payment->paid_centavos)->toBe(750_00)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::DepositPaid)
            ->and(timelineCount($quote, QuoteEventType::PaymentPaid))->toBe(1)
            ->and(timelineCount($quote, QuoteEventType::PaymentUnexpected))->toBe(0)
            // Nothing went through the Pey packages' client.
            ->and(peyFakeFor($quote->worker)->recordedCalls())->toBe([])
            ->and(Pey::recordedCalls())->toBe([]);

        Http::assertSentCount(2);
        Http::assertSent(static fn (Request $request): bool => $request->url() === $quote->worker->peyWebhookUrl());
    })->with(PaymentMethod::cases());

    it('goes from the deposit to a receipt paid in full, paying the latest charge by default', function (): void {
        $quote = acceptedQuote();

        askToPay($quote);
        $this->artisan('jale:simulate-payment')->assertSuccessful();

        $this->actingAs($quote->worker)->post("/quotes/{$quote->token}/request-balance")->assertRedirect();
        auth()->logout();

        askToPay($quote);
        $this->artisan('jale:simulate-payment')->assertSuccessful();

        expect($quote->refresh()->status)->toBe(QuoteStatus::Paid)
            ->and($quote->payments()->where('status', PaymentStatus::Paid)->count())->toBe(2)
            ->and($quote->payments()->where('kind', PaymentKind::Balance)->sole()->status)->toBe(PaymentStatus::Paid);

        $this->get('/r/'.$quote->receipt_token)
            ->assertOk()
            ->assertSeeText('✓ Anticipo pagado')
            ->assertSeeText('✓ Saldo pagado')
            ->assertSeeText('Modo de prueba: los cobros no son reales');
    });

    it('never asks the made-up Pey twice for one charge', function (): void {
        $quote = acceptedQuote();

        askToPay($quote);
        askToPay($quote);

        expect(chargesOf($quote))->toHaveCount(1)
            ->and(madeUpPey($quote->worker)->transactions()->listForApiKey()->items)->toHaveCount(1);
    });

    it('checks and expires charges on the made-up Pey, as on the real one', function (): void {
        $quote = acceptedQuote();
        $lost = askToPay($quote);
        $unpaid = askToPay($quote, PaymentMethod::Qr);

        // The client pays the first one and its webhook never arrives.
        app(FakePeyAccounts::class)->using($quote->worker->ulid, static fn (FakePeyClient $pey) => $pey->simulatePushNotificationPayment((string) $lost->pey_transaction_id));

        $this->travelTo($unpaid->expires_at->copy()->addSeconds(Payment::SETTLE_GRACE_SECONDS + 1));
        $this->artisan('jale:reconcile-payments')->assertSuccessful();

        expect($lost->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and($unpaid->refresh()->status)->toBe(PaymentStatus::Expired)
            ->and($quote->refresh()->status)->toBe(QuoteStatus::DepositPaid)
            ->and(peyFakeFor($quote->worker)->recordedCalls())->toBe([]);
    });
});

describe('the made-up accounts', function (): void {
    it('keeps each worker\'s account apart, with ids nobody else has', function (): void {
        $juans = askToPay(acceptedQuote());
        $anas = askToPay(acceptedQuote(worker: electrician()));

        $juan = $juans->quote->worker;
        $ana = $anas->quote->worker;

        expect($juans->pey_transaction_id)->not->toBe($anas->pey_transaction_id)
            ->and(madeUpPey($juan)->transactions()->get((string) $juans->pey_transaction_id)->id)->toBe($juans->pey_transaction_id)
            ->and(madeUpPey($ana)->transactions()->listForApiKey()->items)->toHaveCount(1)
            ->and(fn () => madeUpPey($ana)->transactions()->get((string) $juans->pey_transaction_id))->toThrow(NotFoundException::class);
    });

    it('keeps an account in the cache, without the worker\'s key, secret or CLABE', function (): void {
        $payment = askToPay(acceptedQuote());
        $worker = $payment->quote->worker;

        $stored = Cache::get('pey-fake:account:'.$worker->ulid);

        expect($stored)->toBeString()
            ->toContain((string) $payment->pey_transaction_id)
            ->not->toContain(PeyConnectionFactory::apiKey())
            ->not->toContain(PeyConnectionFactory::webhookSecret())
            ->not->toContain(PeyConnectionFactory::CLABE);

        // Another process starts with nothing in memory and finds the charge.
        app()->forgetInstance(FakePeyAccounts::class);
        app()->forgetInstance(WorkerPey::class);

        expect(madeUpPey($worker)->transactions()->get((string) $payment->pey_transaction_id)->isPaid())->toBeFalse();
    });

    it('has no account for a worker who never connected one', function (): void {
        $worker = plumber();

        expect(fn () => madeUpPey($worker))->toThrow(ConfigurationException::class)
            ->and(fn () => app(WorkerPey::class)->idempotent($worker->ulid))->toThrow(ConfigurationException::class);

        $quote = acceptedQuote(worker: $worker);

        $this->post("/q/{$quote->token}/pagos", ['method' => 'push'])->assertSessionHas('payment-error');

        expect(chargesOf($quote))->toBe([]);
    });

    it('does not let Jale register a bank account, in this mode either', function (): void {
        expect(fn () => madeUpPey(plumberWhoCharges())->bankAccounts())->toThrow(LogicException::class);
    });
});

describe('jale:simulate-payment', function (): void {
    it('refuses to run with the real Pey', function (): void {
        $payment = askToPay(acceptedQuote());
        config(['jale.pey_mode' => 'live']);

        $this->artisan('jale:simulate-payment', ['payment' => $payment->ulid])
            ->expectsOutputToContain('only runs with PEY_MODE=fake')
            ->assertFailed();

        expect($payment->refresh()->status)->toBe(PaymentStatus::Pending);
        Http::assertNothingSent();
    });

    it('says so when there is no charge to pay', function (array $arguments): void {
        $this->artisan('jale:simulate-payment', $arguments)
            ->expectsOutputToContain('There is no such charge')
            ->assertFailed();

        Http::assertNothingSent();
    })->with([
        'no charge at all' => [[]],
        'an unknown reference' => [['payment' => '01jz0000000000000000000000']],
    ]);

    it('does not pay a notification twice', function (): void {
        $payment = askToPay(acceptedQuote());

        $this->artisan('jale:simulate-payment', ['payment' => $payment->ulid])->assertSuccessful();
        $this->artisan('jale:simulate-payment', ['payment' => $payment->ulid])
            ->expectsOutputToContain('The made-up Pey did not take the payment')
            ->assertFailed();

        // With no reference it looks for a pending charge, and there is none.
        $this->artisan('jale:simulate-payment')
            ->expectsOutputToContain('There is no such charge')
            ->assertFailed();

        expect(timelineCount($payment->quote, QuoteEventType::PaymentPaid))->toBe(1);
        Http::assertSentCount(1);
    });

    it('posts the webhook where it is told to', function (): void {
        $payment = askToPay(acceptedQuote());
        Http::swap(new HttpFactory);
        Http::fake(['*' => Http::response('{"status":"received"}')]);

        $this->artisan('jale:simulate-payment', ['payment' => $payment->ulid, '--url' => 'http://app:8000/webhooks/pey/x'])
            ->expectsOutputToContain('The charge is still pending')
            ->assertSuccessful();

        Http::assertSent(static fn (Request $request): bool => $request->url() === 'http://app:8000/webhooks/pey/x'
            && $request->hasHeader('webhook-signature')
            && str_contains($request->body(), (string) $payment->pey_transaction_id));
    });

    it('fails when the app refuses the webhook', function (): void {
        $payment = askToPay(acceptedQuote());
        // The address answers that the signature is not the worker's.
        Http::swap(new HttpFactory);
        Http::fake(['*' => Http::response('{"error":"invalid_webhook"}', 400)]);

        $this->artisan('jale:simulate-payment', ['payment' => $payment->ulid])
            ->expectsOutputToContain('HTTP 400')
            ->assertFailed();
    });

    it('prints and logs no secret, and no phone', function (): void {
        captureLogs();
        $payment = askToPay(acceptedQuote());

        Artisan::call('jale:simulate-payment', ['payment' => $payment->ulid, '--twice' => true]);

        expect($payment->refresh()->status)->toBe(PaymentStatus::Paid);

        expectNoSecretOfACharge(Artisan::output());
        expectNoSecretOfACharge(capturedLogs());
    });
});

describe('connecting and seeding', function (): void {
    it('accepts any key in "Cobros con CoDi", and asks the real Pey nothing', function (): void {
        $worker = plumber();

        $this->actingAs($worker)->post('/settings/pey', [
            'api_key' => PeyConnectionFactory::apiKey(),
            'webhook_secret' => PeyConnectionFactory::webhookSecret(),
            'clabe' => PeyConnectionFactory::CLABE,
        ])->assertSessionHasNoErrors()->assertRedirect();

        expect($worker->refresh()->canCharge())->toBeTrue()
            ->and(peyFakeFor($worker)->recordedCalls())->toBe([]);
    });

    it('gives the demo worker a made-up account that can charge at once', function (): void {
        Artisan::call('jale:demo-seed');
        $output = Artisan::output();

        $worker = User::query()->where('email', DemoSeed::EMAIL)->sole();
        $connection = PeyConnection::query()->whereBelongsTo($worker, 'worker')->sole();

        expect($worker->canCharge())->toBeTrue()
            ->and($output)->toContain('Fake mode: the worker has a made-up Pey account.')
            ->not->toContain('No Pey account is connected.')
            ->not->toContain($connection->api_key)
            ->not->toContain($connection->webhook_secret)
            ->not->toContain($connection->clabe);

        // Another run keeps the account it has.
        Artisan::call('jale:demo-seed');

        expect(PeyConnection::query()->count())->toBe(1)
            ->and(PeyConnection::query()->sole()->api_key)->toBe($connection->api_key);

        // The seeded quote can be accepted and paid from start to end.
        $quote = Quote::query()->whereBelongsTo($worker, 'worker')->oldest('id')->firstOrFail();

        $this->post("/q/{$quote->token}/aceptar", ['name' => 'María López', 'phone' => '3398765432', 'privacy' => '1'])->assertRedirect();
        askToPay($quote);
        $this->artisan('jale:simulate-payment')->assertSuccessful();

        expect($quote->refresh()->status)->toBe(QuoteStatus::DepositPaid);
    });

    it('connects no account for the demo worker with the real Pey', function (): void {
        config(['jale.pey_mode' => 'live']);

        $this->artisan('jale:demo-seed')->expectsOutputToContain('No Pey account is connected.')->assertSuccessful();

        expect(PeyConnection::query()->count())->toBe(0);
    });
});

describe('one door to Pey', function (): void {
    it('reaches the Pey account of a worker through WorkerPey and nowhere else', function (): void {
        $direct = [];

        foreach (File::allFiles(app_path()) as $file) {
            if ($file->getFilename() !== 'WorkerPey.php' && preg_match('/(?<!\w)Pey::\w+\(/', $file->getContents()) === 1) {
                $direct[] = $file->getRelativePathname();
            }
        }

        // A call to the facade would go to the real Pey in fake mode.
        expect($direct)->toBe([]);
    });
});

describe('telling it apart from the real thing', function (): void {
    it('says on every page that charges are not real', function (Closure $uri): void {
        $quote = acceptedQuote();

        $this->actingAs($quote->worker)->get($uri($quote))
            ->assertOk()
            ->assertSeeText('Modo de prueba: los cobros no son reales y no se mueve dinero.');
    })->with([
        'the client\'s quote' => [fn (Quote $quote): string => '/q/'.$quote->token],
        'the receipt' => [fn (Quote $quote): string => '/r/'.$quote->receipt_token],
        'the worker\'s quote' => [fn (Quote $quote): string => '/quotes/'.$quote->token],
        'the public page' => [fn (Quote $quote): string => '/t/'.$quote->worker->slug],
        'the home page' => [fn (): string => '/'],
    ]);

    it('says it on the sign-in page', function (): void {
        $this->get('/login')->assertOk()->assertSeeText('Modo de prueba');
    });

    it('says nothing of the sort with the real Pey', function (): void {
        config(['jale.pey_mode' => 'live']);
        $quote = acceptedQuote();

        $this->get('/q/'.$quote->token)->assertOk()->assertDontSeeText('Modo de prueba')->assertDontSee('data-fake-mode', false);
        $this->get('/login')->assertOk()->assertDontSeeText('Modo de prueba');
    });

    it('refuses to start in production', function (): void {
        app()->detectEnvironment(static fn (): string => 'production');

        expect(fn () => (new AppServiceProvider(app()))->boot())
            ->toThrow(RuntimeException::class, 'PEY_MODE=fake cannot be used in production');
    });

    it('starts in production with the real Pey', function (): void {
        config(['jale.pey_mode' => 'live']);
        app()->detectEnvironment(static fn (): string => 'production');

        (new AppServiceProvider(app()))->boot();

        expect(PeyMode::current())->toBe(PeyMode::Live);
    });

    it('refuses a mode that is neither of the two', function (mixed $value): void {
        config(['jale.pey_mode' => $value]);

        expect(fn () => PeyMode::current())->toThrow(RuntimeException::class, 'PEY_MODE must be "live" or "fake".');
    })->with(['fak', 'FAKE', '', null, true]);
});

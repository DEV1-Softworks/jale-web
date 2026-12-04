<?php

declare(strict_types=1);

use App\Data\PeyCredentialsData;
use App\Enums\PeyConnectionStatus;
use App\Models\PeyConnection;
use App\Models\Quote;
use App\Models\User;
use App\Pey\WorkerCredentialsResolver;
use Database\Factories\PeyConnectionFactory;
use Dev1\Pey\Exception\ApiException;
use Dev1\Pey\Exception\AuthenticationException;
use Dev1\Pey\Exception\ConfigurationException;
use Dev1\Pey\Exception\ForbiddenException;
use Dev1\Pey\Exception\NetworkException;
use Dev1\Pey\Exception\RateLimitedException;
use Dev1\Pey\Exception\SecretExposureException;
use Dev1\Pey\Exception\ServerException;
use Dev1\Pey\Http\ApiError;
use Dev1\Pey\Laravel\Facades\Pey;
use Dev1\Pey\Security\Secret;
use Dev1\Pey\Testing\FakePeyClient;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Monolog\Handler\TestHandler;

const KEY_REJECTED = 'Pey no aceptó esa llave. Revisa que la copiaste completa e intenta de nuevo.';
const NOTHING_SAVED = 'No pudimos comunicarnos con Pey para comprobar tu llave, así que no guardamos nada. Intenta de nuevo en unos minutos.';
const UNREACHABLE = 'No pudimos comunicarnos con Pey. Intenta de nuevo en unos minutos.';
const BAD_SECRET = 'Copia la clave de avisos que te da Pey. Empieza con whsec_.';
const BAD_CLABE = 'Revisa la CLABE: son 18 dígitos y esta no es válida.';

/**
 * What a worker types in the form. The values differ from the factory's, so
 * a test can tell a new connection from an old one.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function peyForm(array $overrides = []): array
{
    return [
        'api_key' => PeyConnectionFactory::apiKey('Nw82'),
        'webhook_secret' => PeyConnectionFactory::webhookSecret('nuevo'),
        'clabe' => '646180157000000004',
        ...$overrides,
    ];
}

/**
 * An HTTP error from Pey on the call that checks a key.
 *
 * @param  class-string<ApiException>  $class
 */
function peyHttpError(string $class, int $status): Throwable
{
    return $class::fromResponse('GET', '/transaction/api-key', $status, new ApiError(ApiError::UNKNOWN_TYPE, '', null));
}

function peyNetworkError(): Throwable
{
    return NetworkException::create('GET', '/transaction/api-key', false, 'RuntimeException', 'Connection timed out');
}

/**
 * The row as the database holds it, without the model's casts.
 *
 * @return array<string, mixed>
 */
function rawPeyConnection(User $worker): array
{
    return (array) DB::table('pey_connections')->where('user_id', $worker->id)->first();
}

/**
 * Sends every log record, the Pey packages' included, to memory.
 */
function captureLogs(): void
{
    config([
        'logging.channels.captured' => ['driver' => 'monolog', 'handler' => TestHandler::class],
        'logging.default' => 'captured',
        'pey.log_channel' => 'captured',
    ]);
}

/**
 * Everything written to the log, formatted as a log file would have it,
 * stack traces included.
 */
function capturedLogs(): string
{
    $handler = Log::channel('captured')->getLogger()->getHandlers()[0];

    return collect($handler->getRecords())->map(fn ($record): string => (string) $record->formatted)->implode("\n");
}

/**
 * Everything a browser or an operator could read after the given responses:
 * their bodies and headers, the whole session and the log.
 *
 * @param  list<TestResponse>  $responses
 */
function everythingVisible(array $responses): string
{
    $visible = [serialize(session()->all()), capturedLogs()];

    foreach ($responses as $response) {
        $visible[] = (string) $response->headers;
        $visible[] = (string) $response->getContent();
    }

    return implode("\n", $visible);
}

/**
 * Fails when $text holds any of the form's three values, or the first 15
 * characters of one: the length PHP cuts an argument to in a stack trace.
 *
 * @param  array<string, mixed>  $form
 */
function expectNoCredentialIn(string $text, array $form): void
{
    foreach (['api_key', 'webhook_secret', 'clabe'] as $field) {
        expect($text)
            ->not->toContain($form[$field])
            ->not->toContain(substr($form[$field], 0, 15));
    }
}

beforeEach(function (): void {
    Pey::fake();
});

describe('the settings page', function (): void {
    it('sends a guest to sign in', function (string $method, string $uri): void {
        $this->call($method, $uri)->assertRedirect('/login');
    })->with([
        ['GET', '/settings/pey'],
        ['POST', '/settings/pey'],
        ['POST', '/settings/pey/verify'],
    ]);

    it('asks a worker to finish their profile first', function (): void {
        $this->actingAs(User::factory()->notOnboarded()->create())
            ->get('/settings/pey')
            ->assertRedirect(route('onboarding.show'));
    });

    it('shows a worker who has not connected their webhook address and the form', function (): void {
        $worker = plumber();

        $this->actingAs($worker)
            ->get('/settings/pey')
            ->assertOk()
            ->assertSeeText('Todavía no conectas tu cuenta de Pey')
            ->assertSee(url('/webhooks/pey/'.$worker->ulid))
            ->assertSeeText('Conectar mi cuenta de Pey')
            ->assertSeeText('no es un producto de Pey ni de Banco de México')
            ->assertDontSeeText('Probar la conexión');

        expect(peyFakeFor($worker)->recordedCalls())->toBe([]);
    });

    it('shows a connected worker the last 4 characters and nothing more', function (): void {
        $worker = plumber();
        $connection = PeyConnection::factory()->for($worker, 'worker')->create();

        $html = $this->actingAs($worker)
            ->get('/settings/pey')
            ->assertOk()
            ->assertSeeText('Conectada ✓')
            ->assertSeeText('termina en Zq41')
            ->assertSeeText('termina en 7899')
            ->assertSeeText('Probar la conexión')
            ->assertSee(url('/webhooks/pey/'.$worker->ulid))
            ->getContent();

        expect($html)
            ->not->toContain($connection->api_key)
            ->not->toContain($connection->webhook_secret)
            ->not->toContain($connection->clabe)
            ->not->toContain(substr($connection->clabe, 0, 14));
    });

    it('links to it from the menu', function (): void {
        $this->actingAs(plumber())->get('/dashboard')->assertSee(route('pey-connection.show'));
    });
});

describe('connecting a Pey account', function (): void {
    it('checks the key with Pey once and stores the connection', function (): void {
        $this->freezeTime();
        $worker = plumber();

        $this->actingAs($worker)
            ->post('/settings/pey', peyForm())
            ->assertRedirect(route('pey-connection.show'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'pey-connected');

        $connection = $worker->peyConnection()->firstOrFail();

        expect($connection->status)->toBe(PeyConnectionStatus::Connected)
            ->and($connection->key_last4)->toBe('Nw82')
            ->and($connection->clabe_last4)->toBe('0004')
            ->and($connection->verified_at->timestamp)->toBe(now()->timestamp)
            ->and($connection->api_key)->toBe(peyForm()['api_key'])
            ->and($connection->webhook_secret)->toBe(peyForm()['webhook_secret'])
            ->and($connection->clabe)->toBe('646180157000000004')
            ->and($worker->fresh()->canCharge())->toBeTrue();

        // One read call, and nothing that could move money.
        expect(peyFakeFor($worker)->recordedCalls())->toHaveCount(1)
            ->and(peyFakeFor($worker)->callsTo('transactions.listForApiKey'))->toHaveCount(1);

        $this->get('/settings/pey')
            ->assertSeeText('Tu cuenta de Pey quedó conectada.')
            ->assertSeeText('Conectada ✓')
            ->assertSeeText('termina en Nw82')
            ->assertSeeText('termina en 0004');
    });

    it('stores the key, the webhook secret and the CLABE encrypted', function (): void {
        $worker = plumber();
        $form = peyForm();

        $this->actingAs($worker)->post('/settings/pey', $form)->assertSessionHasNoErrors();

        $row = rawPeyConnection($worker);

        foreach (['api_key', 'webhook_secret', 'clabe'] as $column) {
            expect($row[$column])->not->toContain($form[$column])
                ->and(Crypt::decryptString($row[$column]))->toBe($form[$column]);
        }

        expectNoCredentialIn(serialize($row), $form);
    });

    it('accepts a CLABE typed in groups', function (string $typed): void {
        $worker = plumber();

        $this->actingAs($worker)->post('/settings/pey', peyForm(['clabe' => $typed]))->assertSessionHasNoErrors();

        expect($worker->peyConnection()->firstOrFail()->clabe)->toBe('646180157000000004');
    })->with(['646 180 15700000000 4', '646-180-157000000004', ' 646180157000000004 ']);

    it('does not store a key that Pey rejects', function (Throwable $error): void {
        $worker = plumber();
        peyFakeFor($worker)->failNext($error);

        $this->actingAs($worker)
            ->post('/settings/pey', peyForm())
            ->assertRedirect(route('pey-connection.show'))
            ->assertSessionHasErrors(['api_key' => KEY_REJECTED]);

        expect(PeyConnection::query()->count())->toBe(0)
            ->and($worker->fresh()->canCharge())->toBeFalse()
            ->and(peyFakeFor($worker)->recordedCalls())->toHaveCount(1);
    })->with([
        'HTTP 401' => [fn (): Throwable => peyHttpError(AuthenticationException::class, 401)],
        'HTTP 403' => [fn (): Throwable => peyHttpError(ForbiddenException::class, 403)],
    ]);

    it('tells the worker why their account was not connected', function (Throwable $error, string $message): void {
        $worker = plumber();
        peyFakeFor($worker)->failNext($error);

        $this->actingAs($worker)
            ->followingRedirects()
            ->post('/settings/pey', peyForm())
            ->assertOk()
            ->assertSeeText($message)
            ->assertSeeText('Todavía no conectas tu cuenta de Pey')
            ->assertDontSeeText('Conectada ✓');
    })->with([
        'Pey rejects the key' => [fn (): Throwable => peyHttpError(AuthenticationException::class, 401), KEY_REJECTED],
        'Pey cannot be reached' => [fn (): Throwable => peyNetworkError(), NOTHING_SAVED],
    ]);

    it('shows a validation error next to its field', function (): void {
        $this->actingAs(plumber())
            ->followingRedirects()
            ->from('/settings/pey')
            ->post('/settings/pey', peyForm(['clabe' => '646180157000000005']))
            ->assertOk()
            ->assertSeeText(BAD_CLABE);
    });

    it('does not store a key it could not check', function (Throwable $error): void {
        $worker = plumber();
        peyFakeFor($worker)->failNext($error);

        $this->actingAs($worker)
            ->post('/settings/pey', peyForm())
            ->assertRedirect(route('pey-connection.show'))
            ->assertSessionHasErrors(['api_key' => NOTHING_SAVED]);

        expect(PeyConnection::query()->count())->toBe(0)
            ->and(peyFakeFor($worker)->recordedCalls())->toHaveCount(1);
    })->with([
        'a network error' => [fn (): Throwable => peyNetworkError()],
        'HTTP 500' => [fn (): Throwable => peyHttpError(ServerException::class, 500)],
        'HTTP 429' => [fn (): Throwable => peyHttpError(RateLimitedException::class, 429)],
    ]);

    it('forgets a key that Pey did not accept', function (): void {
        $worker = plumber();
        peyFakeFor($worker)->failNext(peyHttpError(AuthenticationException::class, 401));

        $this->actingAs($worker)->post('/settings/pey', peyForm())->assertSessionHasErrors('api_key');

        expect(app(WorkerCredentialsResolver::class)->resolve($worker->ulid))->toBeNull()
            ->and(fn () => Pey::forTenant($worker->ulid))->toThrow(ConfigurationException::class);
    });

    it('says in Spanish what is wrong, without calling Pey', function (array $input, string $field, string $message): void {
        $worker = plumber();

        $this->actingAs($worker)
            ->from('/settings/pey')
            ->post('/settings/pey', peyForm($input))
            ->assertRedirect('/settings/pey')
            ->assertSessionHasErrors([$field => $message]);

        expect(PeyConnection::query()->count())->toBe(0)
            ->and(peyFakeFor($worker)->recordedCalls())->toBe([]);
    })->with([
        'no key' => [['api_key' => ''], 'api_key', 'Escribe tu llave de Pey.'],
        'a key cut short' => [['api_key' => 'abc123'], 'api_key', 'Esa llave parece incompleta. Cópiala completa desde el portal de Pey.'],
        'a key with a space' => [['api_key' => 'jale fake key 0000000000'], 'api_key', 'Una llave de Pey no lleva espacios ni acentos. Cópiala otra vez desde el portal de Pey.'],
        'a key with an accent' => [['api_key' => 'llave-de-josé-0000000000'], 'api_key', 'Una llave de Pey no lleva espacios ni acentos. Cópiala otra vez desde el portal de Pey.'],
        'a key that is too long' => [['api_key' => str_repeat('a', 256)], 'api_key', 'La llave de Pey no debe tener más de 255 caracteres.'],
        'a key that is not text' => [['api_key' => ['a', 'b']], 'api_key', 'La llave de Pey debe ser texto.'],
        'no webhook secret' => [['webhook_secret' => ''], 'webhook_secret', 'Escribe la clave de avisos que te da Pey.'],
        'a secret with another prefix' => [['webhook_secret' => 'sk_'.base64_encode(str_repeat('s', 24))], 'webhook_secret', BAD_SECRET],
        'a secret that is not base64' => [['webhook_secret' => 'whsec_esto no es base64'], 'webhook_secret', BAD_SECRET],
        'a secret that is only the prefix' => [['webhook_secret' => 'whsec_'], 'webhook_secret', BAD_SECRET],
        'no CLABE' => [['clabe' => ''], 'clabe', 'Escribe tu CLABE.'],
        'a CLABE with a wrong check digit' => [['clabe' => '646180157000000005'], 'clabe', BAD_CLABE],
        'a CLABE with 17 digits' => [['clabe' => '64618015700000000'], 'clabe', BAD_CLABE],
        'a CLABE with letters' => [['clabe' => '64618015700000000A'], 'clabe', BAD_CLABE],
        'a CLABE that is not text' => [['clabe' => ['646180157000000004']], 'clabe', 'La CLABE debe ser texto.'],
    ]);

    it('never sends back what the worker typed', function (): void {
        $this->actingAs(plumber())
            ->from('/settings/pey')
            ->post('/settings/pey', peyForm(['clabe' => '646180157000000005']))
            ->assertSessionHasErrors('clabe');

        expect(session()->getOldInput())
            ->not->toHaveKey('api_key')
            ->not->toHaveKey('webhook_secret')
            ->not->toHaveKey('clabe');
    });

    it('replaces the connection when a worker connects again', function (): void {
        $worker = plumber();
        PeyConnection::factory()->for($worker, 'worker')->rejected()->create(['verified_at' => now()->subWeek()]);

        $this->actingAs($worker)->post('/settings/pey', peyForm())->assertSessionHas('status', 'pey-connected');
        $this->actingAs($worker)->post('/settings/pey', peyForm())->assertSessionHas('status', 'pey-connected');

        $connection = $worker->peyConnection()->firstOrFail();

        expect(PeyConnection::query()->count())->toBe(1)
            ->and($connection->status)->toBe(PeyConnectionStatus::Connected)
            ->and($connection->key_last4)->toBe('Nw82')
            ->and($connection->api_key)->toBe(peyForm()['api_key'])
            ->and($connection->verified_at->isToday())->toBeTrue();
    });

    it('keeps the connection a worker had when the new key is not accepted', function (Throwable $error): void {
        $worker = plumber();
        PeyConnection::factory()->for($worker, 'worker')->create();
        $before = rawPeyConnection($worker);
        peyFakeFor($worker)->failNext($error);

        $this->actingAs($worker)->post('/settings/pey', peyForm())->assertSessionHasErrors('api_key');

        expect(rawPeyConnection($worker))->toBe($before)
            ->and($worker->fresh()->canCharge())->toBeTrue()
            ->and(app(WorkerCredentialsResolver::class)->resolve($worker->ulid)?->apiKey->reveal())->toBe(PeyConnectionFactory::apiKey());
    })->with([
        'HTTP 401' => [fn (): Throwable => peyHttpError(AuthenticationException::class, 401)],
        'a network error' => [fn (): Throwable => peyNetworkError()],
    ]);

    it('limits how often a worker can try keys', function (): void {
        $worker = plumber();

        foreach (range(1, 5) as $attempt) {
            $this->actingAs($worker)->post('/settings/pey', peyForm(['api_key' => '']))->assertStatus(302);
        }

        $this->actingAs($worker)->post('/settings/pey', peyForm())->assertTooManyRequests();
        $this->actingAs($worker)->post('/settings/pey/verify')->assertTooManyRequests();

        expect(PeyConnection::query()->count())->toBe(0)
            ->and(peyFakeFor($worker)->recordedCalls())->toBe([]);

        // The limit is per worker: another one is not held back.
        $other = User::factory()->create();
        $this->actingAs($other)->post('/settings/pey', peyForm())->assertSessionHas('status', 'pey-connected');
    });
});

describe('one worker and another', function (): void {
    it('never shows, checks or changes another worker\'s connection', function (): void {
        $juan = plumber();
        PeyConnection::factory()->for($juan, 'worker')->create([
            'api_key' => PeyConnectionFactory::apiKey('Ju4n'),
            'key_last4' => 'Ju4n',
            'clabe' => '111111111111111115',
            'clabe_last4' => '1115',
        ]);
        $before = rawPeyConnection($juan);
        $ana = User::factory()->create();

        $this->actingAs($ana)
            ->get('/settings/pey')
            ->assertOk()
            ->assertSeeText('Todavía no conectas tu cuenta de Pey')
            ->assertSee(url('/webhooks/pey/'.$ana->ulid))
            ->assertDontSee($juan->ulid)
            ->assertDontSee('Ju4n')
            ->assertDontSee('1115');

        // Ana has no connection of her own to check, and no way to name Juan's.
        $this->actingAs($ana)->post('/settings/pey/verify')->assertNotFound();

        $this->actingAs($ana)->post('/settings/pey', peyForm())->assertSessionHas('status', 'pey-connected');

        expect(rawPeyConnection($juan))->toBe($before)
            ->and(PeyConnection::query()->count())->toBe(2)
            ->and(peyFakeFor($juan)->recordedCalls())->toBe([])
            ->and(peyFakeFor($ana)->recordedCalls())->toHaveCount(1);

        $resolver = app(WorkerCredentialsResolver::class);

        expect($resolver->resolve($juan->ulid)?->apiKey->reveal())->toBe(PeyConnectionFactory::apiKey('Ju4n'))
            ->and($resolver->resolve($ana->ulid)?->apiKey->reveal())->toBe(peyForm()['api_key'])
            ->and($resolver->resolve($ana->ulid)?->webhookSecrets[0]->reveal())->toBe(peyForm()['webhook_secret']);
    });

    it('gives every worker a ULID of their own', function (): void {
        $juan = plumber();
        $ana = User::factory()->create();

        expect($juan->ulid)->toMatch('/^[0-9a-z]{26}$/')
            ->and(Str::isUlid($juan->ulid))->toBeTrue()
            ->and($ana->ulid)->not->toBe($juan->ulid)
            ->and($juan->fresh()->ulid)->toBe($juan->ulid)
            ->and($juan->peyWebhookUrl())->toBe(url('/webhooks/pey/'.$juan->ulid));
    });

    it('lets the Pey packages use a connected worker\'s account, and nobody else\'s', function (): void {
        $connected = PeyConnection::factory()->create()->worker;
        $notConnected = User::factory()->create();

        expect(Pey::forTenant($connected->ulid))->toBeInstanceOf(FakePeyClient::class)
            ->and(fn () => Pey::forTenant($notConnected->ulid))->toThrow(ConfigurationException::class)
            ->and(fn () => Pey::forTenant(strtolower((string) Str::ulid())))->toThrow(ConfigurationException::class)
            ->and(fn () => Pey::forTenant((string) $connected->id))->toThrow(ConfigurationException::class);
    });

    it('does not look in the database for a tenant that is not a ULID', function (string $tenant): void {
        PeyConnection::factory()->create();
        DB::enableQueryLog();

        expect(app(WorkerCredentialsResolver::class)->resolve($tenant))->toBeNull()
            ->and(DB::getQueryLog())->toBe([]);
    })->with(['1', 'juan-plomero', "' or 1=1 --", '../../etc/passwd']);

    it('has no platform account and no CLABE allowlist', function (): void {
        expect((string) config('pey.api_key'))->toBe('')
            ->and((string) config('pey.allowed_clabes'))->toBe('')
            ->and(array_filter(config('pey.webhooks.secrets')))->toBe([]);
    });
});

describe('checking the connection again', function (): void {
    it('notes the time when Pey still accepts the key', function (): void {
        $worker = plumber();
        PeyConnection::factory()->for($worker, 'worker')->create(['verified_at' => now()->subWeek()]);
        $this->freezeTime();

        $this->actingAs($worker)
            ->post('/settings/pey/verify')
            ->assertRedirect(route('pey-connection.show'))
            ->assertSessionHas('status', 'pey-verified');

        $connection = $worker->peyConnection()->firstOrFail();

        expect($connection->status)->toBe(PeyConnectionStatus::Connected)
            ->and($connection->verified_at->timestamp)->toBe(now()->timestamp)
            ->and(peyFakeFor($worker)->callsTo('transactions.listForApiKey'))->toHaveCount(1)
            ->and(peyFakeFor($worker)->recordedCalls())->toHaveCount(1);

        $this->get('/settings/pey')->assertSeeText('Pey respondió bien con tu llave.');
    });

    it('marks the connection when Pey no longer accepts the key', function (Throwable $error): void {
        $worker = plumber();
        $checked = now()->subWeek()->startOfSecond();
        PeyConnection::factory()->for($worker, 'worker')->create(['verified_at' => $checked]);
        peyFakeFor($worker)->failNext($error);

        $this->actingAs($worker)
            ->post('/settings/pey/verify')
            ->assertRedirect(route('pey-connection.show'))
            ->assertSessionHas('status', 'pey-rejected');

        $connection = $worker->peyConnection()->firstOrFail();

        expect($connection->status)->toBe(PeyConnectionStatus::Rejected)
            ->and($connection->verified_at->timestamp)->toBe($checked->timestamp)
            ->and($worker->fresh()->canCharge())->toBeFalse();

        $this->actingAs($worker->fresh())
            ->get('/settings/pey')
            ->assertSeeText('✕ Pey ya no acepta tu llave')
            ->assertSeeText('No puedes cobrar hasta que conectes tu cuenta otra vez')
            ->assertDontSeeText('Conectada ✓');

        $this->get('/dashboard')->assertSeeText('Pey ya no acepta tu llave');
    })->with([
        'HTTP 401' => [fn (): Throwable => peyHttpError(AuthenticationException::class, 401)],
        'HTTP 403' => [fn (): Throwable => peyHttpError(ForbiddenException::class, 403)],
    ]);

    it('changes nothing when Pey cannot be reached', function (Throwable $error): void {
        $worker = plumber();
        PeyConnection::factory()->for($worker, 'worker')->create(['verified_at' => now()->subWeek()]);
        $before = rawPeyConnection($worker);
        peyFakeFor($worker)->failNext($error);

        $this->actingAs($worker)
            ->post('/settings/pey/verify')
            ->assertRedirect(route('pey-connection.show'))
            ->assertSessionHas('error', UNREACHABLE);

        expect(rawPeyConnection($worker))->toBe($before);

        $this->get('/settings/pey')->assertSeeText(UNREACHABLE)->assertSeeText('Conectada ✓');
    })->with([
        'a network error' => [fn (): Throwable => peyNetworkError()],
        'HTTP 500' => [fn (): Throwable => peyHttpError(ServerException::class, 500)],
    ]);

    it('answers 404 when there is nothing to check', function (): void {
        $this->actingAs(plumber())->post('/settings/pey/verify')->assertNotFound();
    });
});

describe('reminders', function (): void {
    it('tells a worker who cannot charge yet, on the dashboard and on a quote', function (): void {
        $worker = plumber();
        $quote = Quote::factory()->for($worker, 'worker')->create();

        $this->actingAs($worker)->get('/dashboard')
            ->assertSeeText('Falta conectar tu cuenta de Pey')
            ->assertSee(route('pey-connection.show'));
        $this->actingAs($worker)->get("/quotes/{$quote->token}")
            ->assertSeeText('todavía no puedes cobrar con CoDi');

        PeyConnection::factory()->for($worker, 'worker')->create();
        $worker = $worker->fresh();

        $this->actingAs($worker)->get('/dashboard')
            ->assertDontSeeText('Falta conectar tu cuenta de Pey')
            ->assertDontSeeText('Pey ya no acepta tu llave');
        $this->actingAs($worker)->get("/quotes/{$quote->token}")
            ->assertDontSeeText('todavía no puedes cobrar con CoDi');
    });
});

describe('keeping the credentials secret', function (): void {
    beforeEach(function (): void {
        captureLogs();
        // The debug error page prints the request; production never shows it.
        config(['app.debug' => false]);
        // Stack traces with their arguments and the start of each string:
        // PHP's defaults, and the settings under which a trace could leak.
        ini_set('zend.exception_ignore_args', '0');
        ini_set('zend.exception_string_param_max_len', '15');
    });

    afterEach(function (): void {
        ini_restore('zend.exception_ignore_args');
        ini_restore('zend.exception_string_param_max_len');
    });

    it('leaks nothing when a worker connects', function (): void {
        $worker = plumber();
        $form = peyForm();

        $responses = [
            $this->actingAs($worker)->post('/settings/pey', $form)->assertSessionHas('status', 'pey-connected'),
            $this->get('/settings/pey')->assertOk(),
            $this->get('/dashboard')->assertOk(),
            $this->post('/settings/pey/verify')->assertSessionHas('status', 'pey-verified'),
        ];

        expectNoCredentialIn(everythingVisible($responses), $form);
    });

    it('leaks nothing when Pey rejects the key', function (): void {
        $worker = plumber();
        $form = peyForm();
        peyFakeFor($worker)->failNext(peyHttpError(AuthenticationException::class, 401));

        $responses = [
            $this->actingAs($worker)->post('/settings/pey', $form)->assertRedirect(route('pey-connection.show')),
            $this->get('/settings/pey')->assertOk()->assertSeeText(KEY_REJECTED),
        ];

        expectNoCredentialIn(everythingVisible($responses), $form);
    });

    it('leaks nothing when Pey cannot be reached, and logs why', function (): void {
        $worker = plumber();
        $form = peyForm();
        peyFakeFor($worker)->failNext(peyNetworkError());

        $responses = [
            $this->actingAs($worker)->post('/settings/pey', $form)->assertRedirect(route('pey-connection.show')),
            $this->get('/settings/pey')->assertOk()->assertSeeText(NOTHING_SAVED),
        ];

        expect(capturedLogs())
            ->toContain('Pey could not be reached to check a key.')
            ->toContain('NetworkException')
            ->not->toContain($worker->email)
            ->not->toContain($worker->phone);

        expectNoCredentialIn(everythingVisible($responses), $form);
    });

    it('leaks nothing when the form is not valid', function (array $input, string $message): void {
        $form = peyForm($input);

        $responses = [
            $this->actingAs(plumber())->from('/settings/pey')->post('/settings/pey', $form)->assertRedirect('/settings/pey'),
            $this->get('/settings/pey')->assertOk()->assertSeeText($message),
        ];

        expectNoCredentialIn(everythingVisible($responses), $form);
        expect(PeyConnection::query()->count())->toBe(0);
    })->with([
        'a wrong CLABE' => [['clabe' => '646180157000000005'], BAD_CLABE],
        'a wrong webhook secret' => [['webhook_secret' => 'whsec_esto no es base64, pero es largo'], BAD_SECRET],
        'a key with spaces' => [['api_key' => 'jale fake key with spaces 0000'], 'Una llave de Pey no lleva espacios ni acentos.'],
    ]);

    it('leaks nothing in the error page or the logged stack trace of an unexpected failure', function (): void {
        $worker = plumber();
        $form = peyForm();
        PeyConnection::saving(function (): never {
            throw new RuntimeException('Something nobody expected.');
        });

        $responses = [$this->actingAs($worker)->post('/settings/pey', $form)->assertStatus(500)];

        // The failure was logged with its stack trace and the arguments of
        // each frame, so the check below reads the frames the credentials
        // travelled through. #[SensitiveParameter] hides them there.
        expect(capturedLogs())
            ->toContain('Something nobody expected.')
            ->toContain('PeyConnectionController->store(')
            ->toContain('ConnectPeyAccount->handle(')
            ->toContain('Object(SensitiveParameterValue)')
            ->toContain('[stacktrace]');

        expectNoCredentialIn(everythingVisible($responses), $form);
        expect(PeyConnection::query()->count())->toBe(0);
    });

    it('puts no credential in a job or an event', function (): void {
        Queue::fake();
        $dispatched = [];
        Event::listen('*', function (string $name) use (&$dispatched): void {
            if (str_starts_with($name, 'App\\') || str_starts_with($name, 'Dev1\\')) {
                $dispatched[] = $name;
            }
        });
        $worker = plumber();

        $this->actingAs($worker)->post('/settings/pey', peyForm())->assertSessionHas('status', 'pey-connected');
        $this->actingAs($worker)->post('/settings/pey/verify')->assertSessionHas('status', 'pey-verified');

        Queue::assertNothingPushed();
        expect($dispatched)->toBe([]);
    });

    it('cannot be serialized, printed or turned into JSON by accident', function (): void {
        $form = peyForm();
        $data = new PeyCredentialsData(new Secret($form['api_key']), new Secret($form['webhook_secret']), new Secret($form['clabe']));
        $connection = PeyConnection::factory()->create([
            'api_key' => $form['api_key'],
            'webhook_secret' => $form['webhook_secret'],
            'clabe' => $form['clabe'],
        ]);

        expect(fn () => serialize($data))->toThrow(SecretExposureException::class)
            ->and(fn () => serialize($data->tenantCredentials()))->toThrow(SecretExposureException::class)
            ->and(fn () => serialize($connection->credentials()))->toThrow(SecretExposureException::class)
            ->and($connection->toArray())->not->toHaveKey('api_key')
            ->and($connection->toArray())->not->toHaveKey('webhook_secret')
            ->and($connection->toArray())->not->toHaveKey('clabe');

        expectNoCredentialIn(implode("\n", [
            (string) json_encode($data),
            print_r($data, true),
            var_export($data, true),
            (string) json_encode($data->tenantCredentials()),
            print_r($connection->credentials(), true),
            (string) $data->apiKey,
            $connection->toJson(),
            serialize($connection),
            print_r($connection->fresh(), true),
        ]), $form);
    });
});

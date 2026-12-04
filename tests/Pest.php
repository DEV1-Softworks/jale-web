<?php

declare(strict_types=1);

use App\Enums\QuoteEventType;
use App\Enums\Trade;
use App\Models\Quote;
use App\Models\User;
use App\Pey\WorkerCredentialsResolver;
use Database\Factories\PeyConnectionFactory;
use Dev1\Pey\Laravel\Facades\Pey;
use Dev1\Pey\Laravel\Tenancy\TenantCredentials;
use Dev1\Pey\Security\Secret;
use Dev1\Pey\Testing\FakePeyClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Monolog\Handler\TestHandler;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test case
|--------------------------------------------------------------------------
|
| Feature tests boot the application and start from an empty database.
| Browser tests do the same and drive the pages in a real Chromium.
| Unit tests run on plain PHPUnit, without the framework.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Browser');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * A verified, onboarded worker with known values, at /t/juan-plomero.
 *
 * @param  array<string, mixed>  $overrides
 */
function plumber(array $overrides = []): User
{
    return User::factory()->create([
        'name' => 'Juan Pérez',
        'email' => 'juan@example.com',
        'phone' => '5512345678',
        'trade' => Trade::Plumbing,
        'zone' => 'Iztapalapa, CDMX',
        'slug' => 'juan-plomero',
        'bio' => 'Fugas, instalaciones y boilers.',
        ...$overrides,
    ]);
}

/**
 * The worker's fake Pey client, to make it fail or to count its calls. Call
 * Pey::fake() first.
 *
 * The Pey packages only know a worker once they have connected, so a worker
 * who has not is given credentials for the length of this call.
 */
function peyFakeFor(User $worker): FakePeyClient
{
    return app(WorkerCredentialsResolver::class)->trying(
        $worker->ulid,
        new TenantCredentials(new Secret(PeyConnectionFactory::apiKey())),
        static fn (): FakePeyClient => Pey::tenantFake($worker->ulid),
    );
}

/**
 * How many times an event is in the quote's timeline.
 */
function timelineCount(Quote $quote, QuoteEventType $type): int
{
    return $quote->events()->where('type', $type)->count();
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

/** What a phone and a computer say they are. The way of paying offered first depends on it. */
const PHONE_BROWSER = 'Mozilla/5.0 (Linux; Android 13; SM-A135M) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36';
const COMPUTER_BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

/*
|--------------------------------------------------------------------------
| Browser tests
|--------------------------------------------------------------------------
|
| Pieces of JavaScript that a browser test runs in the page.
|
*/

/**
 * Waits until the page has loaded its stylesheet. A page that was just
 * opened by a click can be read before it is styled, and then every button
 * measures 21 px.
 */
const PAGE_LOADED = 'new Promise((resolve) => document.readyState === "complete" ? resolve() : window.addEventListener("load", resolve, { once: true }))';

/** True when the page does not scroll sideways. */
const FITS_THE_SCREEN = PAGE_LOADED.'.then(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth)';

/**
 * The visible controls shorter than 44 px, as text. A link inside a sentence
 * does not count, nor does a checkbox or a radio button whose label is tall
 * enough to tap.
 */
const SHORT_CONTROLS = PAGE_LOADED.'.then(() => '.<<<'JS'
    [...document.querySelectorAll('a, button, input:not([type=hidden]), select, textarea')]
        .filter((element) => {
            const box = element.getBoundingClientRect();

            if (box.height === 0 || box.width === 0 || box.height >= 43.5) {
                return false;
            }

            if (element.tagName === 'A' && getComputedStyle(element).display === 'inline') {
                return false;
            }

            const label = ['checkbox', 'radio'].includes(element.type) ? element.closest('label') : null;

            return label === null || label.getBoundingClientRect().height < 43.5;
        })
        .map((element) => {
            const name = (element.getAttribute('aria-label') || element.name || element.textContent || '').trim().replace(/\s+/g, ' ');

            return `${element.tagName.toLowerCase()} "${name.slice(0, 30)}" ${Math.round(element.getBoundingClientRect().height)}px`;
        })
    JS.')';

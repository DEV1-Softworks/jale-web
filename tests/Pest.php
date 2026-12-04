<?php

declare(strict_types=1);

use App\Enums\Trade;
use App\Models\User;
use App\Pey\WorkerCredentialsResolver;
use Database\Factories\PeyConnectionFactory;
use Dev1\Pey\Laravel\Facades\Pey;
use Dev1\Pey\Laravel\Tenancy\TenantCredentials;
use Dev1\Pey\Security\Secret;
use Dev1\Pey\Testing\FakePeyClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

/*
|--------------------------------------------------------------------------
| Browser tests
|--------------------------------------------------------------------------
|
| Pieces of JavaScript that a browser test runs in the page.
|
*/

/** True when the page does not scroll sideways. */
const FITS_THE_SCREEN = 'document.documentElement.scrollWidth <= document.documentElement.clientWidth';

/**
 * The visible controls shorter than 44 px, as text. A link inside a sentence
 * does not count, nor does a checkbox whose label is tall enough to tap.
 */
const SHORT_CONTROLS = <<<'JS'
    [...document.querySelectorAll('a, button, input:not([type=hidden]), select, textarea')]
        .filter((element) => {
            const box = element.getBoundingClientRect();

            if (box.height === 0 || box.width === 0 || box.height >= 43.5) {
                return false;
            }

            if (element.tagName === 'A' && getComputedStyle(element).display === 'inline') {
                return false;
            }

            const label = element.type === 'checkbox' ? element.closest('label') : null;

            return label === null || label.getBoundingClientRect().height < 43.5;
        })
        .map((element) => {
            const name = (element.getAttribute('aria-label') || element.name || element.textContent || '').trim().replace(/\s+/g, ' ');

            return `${element.tagName.toLowerCase()} "${name.slice(0, 30)}" ${Math.round(element.getBoundingClientRect().height)}px`;
        })
    JS;

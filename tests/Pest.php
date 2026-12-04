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
| Unit tests run on plain PHPUnit, without the framework.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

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

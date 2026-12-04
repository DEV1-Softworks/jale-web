<?php

declare(strict_types=1);

use App\Enums\Trade;
use App\Models\User;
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

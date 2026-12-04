<?php

declare(strict_types=1);

use App\Enums\Trade;
use App\Models\User;

function onboardingData(array $overrides = []): array
{
    return [
        'phone' => '55 1234 5678',
        'trade' => 'plomeria',
        'zone' => 'Iztapalapa, CDMX',
        'slug' => 'juan-plomero',
        'bio' => 'Fugas, instalaciones y boilers.',
        ...$overrides,
    ];
}

it('sends a new worker to onboarding right after registering', function (): void {
    $this->post('/register', [
        'name' => 'Juan Pérez',
        'email' => 'juan@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertRedirect('/onboarding');

    $this->get('/onboarding')
        ->assertOk()
        ->assertSee('Arma tu página')
        ->assertSee('value="juan-perez"', escape: false);
});

it('keeps a worker who has not onboarded out of the app', function (string $uri): void {
    $this->actingAs(User::factory()->notOnboarded()->create())
        ->get($uri)
        ->assertRedirect('/onboarding');
})->with(['/dashboard', '/leads']);

it('sends a guest to sign in', function (string $method, string $uri): void {
    $this->{$method}($uri)->assertRedirect('/login');
})->with([
    ['get', '/onboarding'],
    ['post', '/onboarding'],
    ['put', '/profile/worker'],
    ['get', '/dashboard'],
]);

it('saves the profile and opens the dashboard', function (): void {
    $user = User::factory()->notOnboarded()->create();

    $this->actingAs($user)
        ->post('/onboarding', onboardingData())
        ->assertSessionHasNoErrors()
        ->assertRedirect('/dashboard');

    $user->refresh();

    expect($user->isOnboarded())->toBeTrue()
        ->and($user->phone)->toBe('5512345678')
        ->and($user->trade)->toBe(Trade::Plumbing)
        ->and($user->zone)->toBe('Iztapalapa, CDMX')
        ->and($user->slug)->toBe('juan-plomero')
        ->and($user->bio)->toBe('Fugas, instalaciones y boilers.');

    $this->get('/dashboard')
        ->assertOk()
        ->assertSee('Tu página está lista')
        ->assertSee(url('/t/juan-plomero'));
});

it('lowercases the link and accepts an empty description', function (): void {
    $user = User::factory()->notOnboarded()->create();

    $this->actingAs($user)
        ->post('/onboarding', onboardingData(['slug' => 'Juan-Plomero', 'bio' => '']))
        ->assertSessionHasNoErrors();

    expect($user->refresh()->slug)->toBe('juan-plomero')
        ->and($user->bio)->toBeNull();
});

it('explains in Spanish what is wrong', function (array $overrides, string $field, string $message): void {
    User::factory()->create(['slug' => 'ya-ocupado']);

    $this->actingAs(User::factory()->notOnboarded()->create())
        ->from('/onboarding')
        ->post('/onboarding', onboardingData($overrides))
        ->assertRedirect('/onboarding')
        ->assertSessionHasErrors([$field => $message]);
})->with([
    'no phone' => [['phone' => ''], 'phone', 'El teléfono es obligatorio.'],
    'a short phone' => [['phone' => '55 1234'], 'phone', 'El teléfono debe tener 10 dígitos.'],
    'a phone from another country' => [['phone' => '+1 415 555 2671'], 'phone', 'El teléfono debe tener 10 dígitos.'],
    'no trade' => [['trade' => ''], 'trade', 'El oficio es obligatorio.'],
    'an unknown trade' => [['trade' => 'astronauta'], 'trade', 'El valor elegido para el oficio no es válido.'],
    'no zone' => [['zone' => ''], 'zone', 'La zona es obligatorio.'],
    'no link' => [['slug' => ''], 'slug', 'El enlace es obligatorio.'],
    'a link with spaces' => [['slug' => 'juan plomero'], 'slug', 'Usa solo minúsculas, números y guiones, por ejemplo juan-plomero.'],
    'a link that ends in a hyphen' => [['slug' => 'juan-'], 'slug', 'Usa solo minúsculas, números y guiones, por ejemplo juan-plomero.'],
    'a link with an accent' => [['slug' => 'juan-pérez'], 'slug', 'Usa solo minúsculas, números y guiones, por ejemplo juan-plomero.'],
    'a link that is too short' => [['slug' => 'jp'], 'slug', 'El enlace debe tener al menos 3 caracteres.'],
    'a link another worker uses' => [['slug' => 'ya-ocupado'], 'slug', 'El enlace ya está en uso.'],
    'a description that is too long' => [['bio' => str_repeat('a', 281)], 'bio', 'La descripción no debe tener más de 280 caracteres.'],
]);

it('does not ask an onboarded worker again', function (): void {
    $this->actingAs(User::factory()->create())
        ->get('/onboarding')
        ->assertRedirect('/dashboard');
});

it('suggests a free link built from the name', function (): void {
    User::factory()->create(['slug' => 'maria-lopez']);
    User::factory()->create(['slug' => 'maria-lopez-2']);

    expect(User::suggestSlug('María López'))->toBe('maria-lopez-3')
        ->and(User::suggestSlug('José Ángel Núñez'))->toBe('jose-angel-nunez')
        ->and(User::suggestSlug('李'))->toBe('trabajador')
        ->and(strlen(User::suggestSlug(str_repeat('Maximiliano ', 8))))->toBeLessThanOrEqual(User::SLUG_MAX_LENGTH);
});

it('lets a worker sign out from onboarding', function (): void {
    $this->actingAs(User::factory()->notOnboarded()->create())
        ->get('/onboarding')
        ->assertSee(route('logout'));
});

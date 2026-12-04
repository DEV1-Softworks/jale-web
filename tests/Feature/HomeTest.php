<?php

declare(strict_types=1);

use App\Models\User;

it('presents Jale to a visitor in Spanish', function (): void {
    $this->get('/')
        ->assertOk()
        ->assertSee('Cotiza desde tu celular')
        ->assertSee('Crear mi cuenta')
        ->assertSee('Ya tengo cuenta');
});

it('never presents itself as an official Pey or Banco de México product', function (): void {
    $this->get('/')
        ->assertSee('No es un producto oficial de Pey ni de Banco de México.');
});

it('sends a signed-in worker to their home', function (): void {
    $this->actingAs(User::factory()->create())
        ->get('/')
        ->assertOk()
        ->assertSee('Ir a mi inicio')
        ->assertDontSee('Crear mi cuenta');
});

it('loads no third-party fonts or scripts', function (string $uri): void {
    $html = $this->get($uri)->assertOk()->getContent();

    expect($html)->not->toContain('fonts.bunny.net')
        ->not->toContain('fonts.googleapis.com')
        ->not->toContain('cdn.');
})->with(['/', '/login', '/register', '/privacidad']);

it('answers the health check', function (): void {
    $this->get('/up')->assertOk();
});

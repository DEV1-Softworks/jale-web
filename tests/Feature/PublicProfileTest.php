<?php

declare(strict_types=1);

it('shows a worker to anyone with the link', function (): void {
    plumber();

    $this->get('/t/juan-plomero')
        ->assertOk()
        ->assertSee('Juan Pérez')
        ->assertSee('Plomería')
        ->assertSee('Iztapalapa, CDMX')
        ->assertSee('Fugas, instalaciones y boilers.')
        ->assertSee('Pedir cotización')
        ->assertSee(route('privacy'));
});

it('never shows the worker\'s phone or email', function (): void {
    plumber();

    $html = $this->get('/t/juan-plomero')->assertOk()->getContent();

    expect($html)->not->toContain('5512345678')
        ->not->toContain('1234')
        ->not->toContain('juan@example.com');
});

it('answers 404 for an unknown link', function (string $uri): void {
    plumber();

    $this->get($uri)->assertNotFound();
})->with(['/t/nadie', '/t/JUAN-PLOMERO-2', '/t/1', '/t/juan-plomero/extra']);

it('escapes what the worker wrote', function (): void {
    plumber(['bio' => '<script>alert(1)</script>']);

    $this->get('/t/juan-plomero')
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', escape: false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', escape: false);
});

it('loads no JavaScript and nothing from another origin', function (): void {
    plumber();

    $html = $this->get('/t/juan-plomero')->assertOk()->getContent();

    expect($html)->not->toContain('<script')
        ->not->toContain('fonts.')
        ->not->toContain('cdn.');
});

it('is rate-limited', function (): void {
    plumber();

    foreach (range(1, 60) as $attempt) {
        $this->get('/t/juan-plomero')->assertOk();
    }

    $this->get('/t/juan-plomero')->assertTooManyRequests();
    $this->get('/t/nadie')->assertTooManyRequests();
});

it('explains privacy in Spanish', function (): void {
    $this->get('/privacidad')
        ->assertOk()
        ->assertSee('Aviso de privacidad')
        ->assertSee('tu nombre, tu teléfono y el mensaje que escribes')
        ->assertSee('Cómo pedir que los borremos')
        ->assertSee('no es un producto oficial de Pey ni de Banco de México');
});

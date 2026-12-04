<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/**
 * The framework's own error pages carry inline styles, which the Content
 * Security Policy blocks, and they are in English.
 */
function expectNoInlineCode(string $html): void
{
    expect($html)
        ->not->toMatch('/<style\b/i')
        ->not->toMatch('/\sstyle\s*=/i')
        ->not->toMatch('/<script\b/i')
        ->not->toMatch('/\son[a-z]+\s*=\s*["\']/i')
        ->toContain('/build/assets/');
}

it('answers an unknown page in Spanish, with nothing the policy blocks', function (string $uri): void {
    $response = $this->get($uri)->assertNotFound()
        ->assertSeeText('No encontramos esta página')
        ->assertSeeText('Ir al inicio')
        ->assertDontSeeText('Not Found');

    expectNoInlineCode($response->getContent());
    expect($response->headers->get('Content-Security-Policy'))->toContain("style-src 'self'");
})->with(['/q/01jabcdefghjkmnpqrstvwxyz0', '/t/nadie', '/no-existe']);

it('has a page in Spanish for every error a person can meet', function (int $status, string $title): void {
    Route::get('/_error/{status}', fn (int $status) => abort($status))->middleware('web');
    config(['app.debug' => false]);

    $response = $this->get("/_error/{$status}")->assertStatus($status)->assertSeeText($title);

    expectNoInlineCode($response->getContent());
})->with([
    [403, 'No tienes acceso a esta página'],
    [404, 'No encontramos esta página'],
    [419, 'La página caducó'],
    [429, 'Demasiados intentos'],
    [500, 'Algo salió mal'],
    [503, 'Estamos en mantenimiento'],
]);

it('shows the Spanish page when something breaks, without the reason', function (): void {
    Route::get('/_broken', fn () => throw new RuntimeException('The database password is hunter2.'))->middleware('web');
    config(['app.debug' => false]);

    $response = $this->get('/_broken')->assertStatus(500)->assertSeeText('Algo salió mal');

    expect($response->getContent())->not->toContain('hunter2')->not->toContain('RuntimeException');
    expectNoInlineCode($response->getContent());
});

it('shows the Spanish page when a limit is reached', function (): void {
    plumber();

    foreach (range(1, 60) as $attempt) {
        $this->get('/t/juan-plomero')->assertOk();
    }

    $this->get('/t/juan-plomero')->assertTooManyRequests()->assertSeeText('Demasiados intentos');
});

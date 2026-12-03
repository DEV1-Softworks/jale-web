<?php

declare(strict_types=1);

it('uses Mexican Spanish by default', function (): void {
    expect(app()->getLocale())->toBe('es_MX');
});

it('shows the sign-in page in Spanish', function (): void {
    $this->get('/login')
        ->assertOk()
        ->assertSee('Iniciar sesión')
        ->assertSee('Correo electrónico')
        ->assertSee('lang="es-MX"', escape: false);
});

it('writes validation errors in Spanish, naming the field', function (): void {
    $this->post('/register', ['name' => '', 'email' => 'no-es-un-correo', 'password' => 'x'])
        ->assertSessionHasErrors([
            'name' => 'El nombre es obligatorio.',
            'email' => 'El correo electrónico debe ser un correo electrónico válido.',
        ]);
});

it('answers a failed sign-in in Spanish', function (): void {
    $this->post('/login', ['email' => 'nadie@example.com', 'password' => 'incorrecta'])
        ->assertSessionHasErrors(['email' => 'El correo o la contraseña no son correctos.']);
});

it('translates every validation rule the framework ships', function (): void {
    $english = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
    $spanish = require lang_path('es_MX/validation.php');

    unset($english['custom'], $english['attributes']);

    $missing = [];
    foreach ($english as $rule => $message) {
        foreach (is_array($message) ? array_keys($message) : [null] as $variant) {
            $line = $variant === null ? ($spanish[$rule] ?? null) : ($spanish[$rule][$variant] ?? null);
            if (! is_string($line) || $line === '') {
                $missing[] = $variant === null ? $rule : $rule.'.'.$variant;
            }
        }
    }

    expect($missing)->toBe([]);
});

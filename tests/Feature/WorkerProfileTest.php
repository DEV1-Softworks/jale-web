<?php

declare(strict_types=1);

use App\Enums\Trade;
use App\Models\User;

it('shows the worker their public profile fields', function (): void {
    $user = User::factory()->create(['slug' => 'ana-carpintera', 'zone' => 'Zapopan']);

    $this->actingAs($user)
        ->get('/profile')
        ->assertOk()
        ->assertSee('Tu página pública')
        ->assertSee('value="ana-carpintera"', escape: false)
        ->assertSee('value="Zapopan"', escape: false);
});

it('updates the public profile', function (): void {
    $user = User::factory()->create(['trade' => Trade::Carpentry]);

    $this->actingAs($user)
        ->put('/profile/worker', [
            'phone' => '3312345678',
            'trade' => 'electricidad',
            'zone' => 'Guadalajara',
            'slug' => 'ana-electricista',
            'bio' => 'Instalaciones residenciales.',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile');

    $user->refresh();

    expect($user->trade)->toBe(Trade::Electricity)
        ->and($user->slug)->toBe('ana-electricista')
        ->and($user->phone)->toBe('3312345678');
});

it('lets a worker keep their own link', function (): void {
    $user = User::factory()->create(['slug' => 'ana-carpintera']);

    $this->actingAs($user)
        ->put('/profile/worker', [
            'phone' => '3312345678',
            'trade' => 'carpinteria',
            'zone' => 'Zapopan',
            'slug' => 'ana-carpintera',
        ])
        ->assertSessionHasNoErrors();
});

it('never gives a worker the link of another', function (): void {
    $other = User::factory()->create(['slug' => 'ana-carpintera']);
    $user = User::factory()->create(['slug' => 'luis-carpintero']);

    $this->actingAs($user)
        ->from('/profile')
        ->put('/profile/worker', [
            'phone' => '3312345678',
            'trade' => 'carpinteria',
            'zone' => 'Zapopan',
            'slug' => 'ana-carpintera',
        ])
        ->assertSessionHasErrors(['slug' => 'El enlace ya está en uso.']);

    expect($user->refresh()->slug)->toBe('luis-carpintero')
        ->and($other->refresh()->slug)->toBe('ana-carpintera');
});

it('only ever changes the signed-in worker', function (): void {
    $other = User::factory()->create(['zone' => 'Monterrey']);

    $this->actingAs(User::factory()->create())
        ->put('/profile/worker', [
            'id' => $other->id,
            'user_id' => $other->id,
            'phone' => '3312345678',
            'trade' => 'limpieza',
            'zone' => 'Zapopan',
            'slug' => 'otra-persona',
        ])
        ->assertSessionHasNoErrors();

    expect($other->refresh()->zone)->toBe('Monterrey');
});

it('names every trade in Spanish', function (Trade $trade, string $label): void {
    expect($trade->label())->toBe($label);
})->with([
    [Trade::Mechanics, 'Mecánica'],
    [Trade::Carpentry, 'Carpintería'],
    [Trade::Cleaning, 'Limpieza'],
    [Trade::Plumbing, 'Plomería'],
    [Trade::Electricity, 'Electricidad'],
    [Trade::Other, 'Otro oficio'],
]);

it('builds factory workers that fit the columns', function (): void {
    $users = User::factory()->count(50)->make();

    expect($users->max(fn (User $user): int => strlen((string) $user->slug)))->toBeLessThanOrEqual(User::SLUG_MAX_LENGTH)
        ->and($users->max(fn (User $user): int => mb_strlen((string) $user->zone)))->toBeLessThanOrEqual(80)
        ->and($users->max(fn (User $user): int => mb_strlen((string) $user->bio)))->toBeLessThanOrEqual(280)
        ->and($users->every(fn (User $user): bool => preg_match('/^\d{10}$/', (string) $user->phone) === 1))->toBeTrue();
});

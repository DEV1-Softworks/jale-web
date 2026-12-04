<?php

declare(strict_types=1);

use App\Models\User;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

it('sends a queued verification email when a worker registers', function (): void {
    Notification::fake();

    $this->post('/register', [
        'name' => 'Juan Pérez',
        'email' => 'juan@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $user = User::query()->where('email', 'juan@example.com')->firstOrFail();

    Notification::assertSentTo($user, QueuedVerifyEmail::class);

    expect(new QueuedVerifyEmail)->toBeInstanceOf(ShouldQueue::class)
        ->and($user->hasVerifiedEmail())->toBeFalse();
});

it('lets an unverified worker use the app and tells them what is missing', function (): void {
    $user = User::factory()->unverified()->create(['email' => 'juan@example.com']);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('Falta verificar tu correo')
        ->assertSee('juan@example.com');
});

it('shows no reminder to a verified worker', function (): void {
    $this->actingAs(User::factory()->create())
        ->get('/dashboard')
        ->assertOk()
        ->assertDontSee('Falta verificar tu correo');
});

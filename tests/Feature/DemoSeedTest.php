<?php

declare(strict_types=1);

use App\Console\Commands\DemoSeed;
use App\Enums\QuoteStatus;
use App\Models\PeyConnection;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

// `php artisan jale:demo-seed`: a worker and a quote to show Jale with.

it('creates a worker who can sign in and a quote the client can open', function (): void {
    $this->artisan('jale:demo-seed')->assertSuccessful();

    $worker = User::query()->where('email', DemoSeed::EMAIL)->sole();
    $quote = Quote::query()->whereBelongsTo($worker, 'worker')->sole();

    expect($worker->hasVerifiedEmail())->toBeTrue()
        ->and($worker->isOnboarded())->toBeTrue()
        ->and($worker->canCharge())->toBeFalse()
        ->and(PeyConnection::query()->count())->toBe(0)
        ->and($quote->status)->toBe(QuoteStatus::Sent)
        // 900.00 + 2 × 180.00 + 240.00, half of it as the deposit.
        ->and($quote->total_centavos)->toBe(1_500_00)
        ->and($quote->deposit_centavos)->toBe(750_00)
        ->and($quote->balance_centavos)->toBe(750_00)
        ->and($quote->items()->count())->toBe(3);

    $this->get('/t/'.DemoSeed::SLUG)->assertOk()->assertSeeText('Juan Pérez (demo)');
    $this->get('/q/'.$quote->token)->assertOk()->assertSeeText('Reparación de fuga en baño')->assertSeeText('$1,500.00');
    $this->actingAs($worker)->get('/quotes/'.$quote->token)->assertOk()->assertSeeText('María López');
});

it('prints a random password once and stores only its hash', function (): void {
    Artisan::call('jale:demo-seed');
    $output = Artisan::output();

    expect(preg_match('/Password \(shown only now\): ([A-Za-z0-9]{20})\s/', $output, $match))->toBe(1);

    $worker = User::query()->where('email', DemoSeed::EMAIL)->sole();

    expect(Hash::check($match[1], $worker->password))->toBeTrue()
        ->and($worker->getRawOriginal('password'))->not->toContain($match[1])
        ->and($output)->toContain('No Pey account is connected.');

    // Another run makes another password for nobody: a different one each time.
    $worker->delete();
    Artisan::call('jale:demo-seed');

    expect(Artisan::output())->not->toContain($match[1]);
});

it('keeps the worker and their password on a second run, and adds a quote', function (): void {
    Artisan::call('jale:demo-seed');
    $password = User::query()->where('email', DemoSeed::EMAIL)->sole()->password;

    Artisan::call('jale:demo-seed');
    $output = Artisan::output();

    expect(User::query()->count())->toBe(1)
        ->and(User::query()->sole()->password)->toBe($password)
        ->and(Quote::query()->count())->toBe(2)
        ->and($output)->toContain('Password: the one printed when the worker was created.')
        ->not->toContain('shown only now');
});

it('uses the phone it is given for the worker and the client, and a number nobody has otherwise', function (?string $option, string $phone): void {
    $this->artisan('jale:demo-seed', $option === null ? [] : ['--phone' => $option])->assertSuccessful();

    expect(User::query()->sole()->phone)->toBe($phone)
        ->and(Quote::query()->sole()->client_phone)->toBe($phone);
})->with([
    'no phone' => [null, '5500000000'],
    'a phone' => ['3312345678', '3312345678'],
]);

it('refuses a phone that does not have 10 digits', function (string $phone): void {
    $this->artisan('jale:demo-seed', ['--phone' => $phone])
        ->expectsOutputToContain('The phone must have 10 digits.')
        ->assertFailed();

    expect(User::query()->count())->toBe(0);
})->with(['331234', '33 1234 5678', '+523312345678', 'abcdefghij']);

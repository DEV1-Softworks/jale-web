<?php

declare(strict_types=1);

use App\Enums\QuoteEventType;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\PeyConnection;
use App\Models\Quote;
use App\Models\QuoteEvent;
use App\Models\QuoteItem;
use App\Models\User;

// The notice at /privacidad is a promise. These tests keep it complete, and
// keep the app doing what it says.

it('says what is stored about a client and what for', function (): void {
    $this->get('/privacidad')
        ->assertOk()
        ->assertSee('Aviso de privacidad')
        ->assertSee('Si aceptas una cotización: el nombre y el teléfono que escribes al aceptarla, para que el trabajador pueda enviarte el cobro con CoDi.')
        ->assertSee('Si pides una cotización: tu nombre, tu teléfono y el mensaje que escribes.')
        ->assertSee('No guardamos la cuenta bancaria de quien paga.')
        ->assertSee('No vendemos tus datos ni los usamos para publicidad.');
});

it('says how to ask for deletion, with an address to write to', function (): void {
    config(['mail.from.address' => 'hola@jale.test']);

    $this->get('/privacidad')
        ->assertOk()
        ->assertSee('Cómo pedir que los borremos')
        ->assertSee('mailto:hola@jale.test', escape: false)
        ->assertSee('dinos el teléfono que usaste')
        ->assertSee('puedes eliminar tu cuenta y todos sus datos desde tu perfil');
});

it('says how long the data is kept', function (): void {
    $this->get('/privacidad')
        ->assertSee('Cuánto tiempo los guardamos')
        ->assertSee('Mientras el trabajador conserve su cuenta en Jale, o hasta que nos pidas borrarlos.');
});

it('never presents Jale as an official Pey or Banco de México product', function (): void {
    $this->get('/privacidad')
        ->assertSee('no es un producto oficial de Pey ni de Banco de México');
});

it('is one tap away from the pages a client opens', function (Closure $uri): void {
    $quote = Quote::factory()->for(plumber(), 'worker')->accepted()->create();

    $this->get($uri($quote))
        ->assertOk()
        ->assertSee(route('privacy'), escape: false);
})->with([
    'the quote' => [fn (Quote $quote): string => '/q/'.$quote->token],
    'the receipt' => [fn (Quote $quote): string => '/r/'.$quote->receipt_token],
    'the worker\'s public page' => [fn (Quote $quote): string => '/t/'.$quote->worker->slug],
]);

it('deletes everything about a worker\'s clients when the worker deletes their account', function (): void {
    $worker = plumberWhoCharges();
    Lead::factory()->for($worker, 'worker')->create();
    $quote = Quote::factory()->for($worker, 'worker')->depositPaid()->create();
    Payment::factory()->for($quote)->paid()->create();
    $quote->record(QuoteEventType::PaymentPaid, []);

    expect(PeyConnection::query()->count())->toBe(1)
        ->and(QuoteItem::query()->count())->toBeGreaterThan(0)
        ->and(QuoteEvent::query()->count())->toBeGreaterThan(0);

    $this->actingAs($worker)
        ->delete('/profile', ['password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/');

    expect(User::query()->count())->toBe(0)
        ->and(PeyConnection::query()->count())->toBe(0)
        ->and(Lead::query()->count())->toBe(0)
        ->and(Quote::query()->count())->toBe(0)
        ->and(QuoteItem::query()->count())->toBe(0)
        ->and(QuoteEvent::query()->count())->toBe(0)
        ->and(Payment::query()->count())->toBe(0);
});

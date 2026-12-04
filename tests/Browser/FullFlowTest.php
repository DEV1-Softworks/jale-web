<?php

declare(strict_types=1);

use App\Enums\PaymentKind;
use App\Enums\PaymentStatus;
use App\Enums\QuoteEventType;
use App\Enums\QuoteStatus;
use App\Models\Payment;
use App\Models\Quote;
use Dev1\Pey\Laravel\Facades\Pey;
use Dev1\Pey\Laravel\Testing\InteractsWithPey;

// The whole of Jale in one go, on a phone 360 px wide and without Pey: a
// worker writes a quote, the client accepts it and pays the deposit, the
// worker asks for the balance, the client pays it, and both have a receipt.

uses(InteractsWithPey::class);

beforeEach(function (): void {
    Pey::fake();
});

it('takes a quote from the worker\'s phone to a receipt paid in full', function (): void {
    $worker = plumberWhoCharges();

    // The worker writes the quote.
    $this->actingAs($worker)->visit('/quotes/create')->on()->galaxyS22()
        ->fill('title', 'Cambio de llave')
        ->fill('client_name', 'Laura Díaz')
        ->fill('client_phone', '3398765432')
        ->fill('item-0-description', 'Mano de obra')
        ->fill('item-0-unit_price', '1,000.50')
        ->click('[x-on\:click="add()"]')
        ->fill('item-1-description', 'Llave mezcladora')
        ->fill('item-1-quantity', '2')
        ->fill('item-1-unit_price', '250')
        ->click('[action$="/quotes"] [type="submit"]')
        ->assertSee('Enviar por WhatsApp')
        ->assertNoJavaScriptErrors();

    $quote = Quote::query()->whereBelongsTo($worker, 'worker')->sole();

    // Sending opens WhatsApp, which is another site: the test stops at the
    // address it would open, with the client's link in the message.
    $this->actingAs($worker)->post("/quotes/{$quote->token}/send")
        ->assertRedirectContains('https://wa.me/523398765432?text=')
        ->assertRedirectContains(rawurlencode($quote->publicUrl()));

    auth()->logout();

    // The client opens the link, with no account, and accepts.
    $page = $this->visit('/q/'.$quote->token)->withUserAgent(PHONE_BROWSER)->on()->galaxyS22();

    $page->assertSee('Cambio de llave')
        ->assertSee('$1,500.50')
        ->fill('phone', '33 9876 5432')
        ->check('privacy')
        ->submit()
        ->assertSee('Listo, aceptaste la cotización.')
        ->assertSee('Paga el anticipo')
        ->assertSee('$750.25');

    // They ask for the deposit and approve it in their bank's app.
    $page->submit()->assertSee('Enviamos el cobro al celular 33 •••• ••32.');

    $deposit = Payment::query()->whereBelongsTo($quote)->sole();
    $paid = peyFakeFor($worker)->simulatePushNotificationPayment((string) $deposit->pey_transaction_id);

    // Pey calls the worker's address, and then delivers the same call again.
    $this->postPeyWebhook($paid, id: 'msg_deposit', tenant: $worker->ulid)->assertOk()->assertExactJson(['status' => 'received']);
    $this->postPeyWebhook($paid, id: 'msg_deposit', tenant: $worker->ulid)->assertOk()->assertExactJson(['status' => 'duplicate']);

    $page->wait(5)
        ->assertSee('Estado: Anticipo pagado')
        ->assertSee('✓ Anticipo pagado')
        ->assertDontSee('¿Cómo quieres pagar?')
        ->assertNoJavaScriptErrors();

    expect($deposit->refresh()->status)->toBe(PaymentStatus::Paid)
        ->and($deposit->amount_centavos)->toBe(75_025)
        ->and($quote->refresh()->status)->toBe(QuoteStatus::DepositPaid)
        ->and(timelineCount($quote, QuoteEventType::PaymentPaid))->toBe(1);

    // The work is done: the worker asks for the balance, by WhatsApp again.
    $this->actingAs($worker)->post("/quotes/{$quote->token}/request-balance")
        ->assertRedirectContains('https://wa.me/523398765432?text=');

    auth()->logout();

    expect($quote->refresh()->status)->toBe(QuoteStatus::BalanceRequested);

    // The client pays the balance from the same link.
    $page = $this->visit('/q/'.$quote->token)->withUserAgent(PHONE_BROWSER)->on()->galaxyS22();

    $page->assertSee('Paga el saldo')
        ->submit()
        ->assertSee('Enviamos el cobro al celular 33 •••• ••32.');

    $balance = Payment::query()->whereBelongsTo($quote)->where('kind', PaymentKind::Balance)->sole();
    $paid = peyFakeFor($worker)->simulatePushNotificationPayment((string) $balance->pey_transaction_id);

    $this->postPeyWebhook($paid, id: 'msg_balance', tenant: $worker->ulid)->assertOk()->assertExactJson(['status' => 'received']);
    $this->postPeyWebhook($paid, id: 'msg_balance', tenant: $worker->ulid)->assertOk()->assertExactJson(['status' => 'duplicate']);

    $page->wait(5)
        ->assertSee('Estado: Pagada')
        ->assertSee('✓ Saldo pagado')
        ->assertDontSee('¿Cómo quieres pagar?')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs()
        ->assertScript(FITS_THE_SCREEN);

    // One transition for each part, however many times Pey called, and one
    // request to Pey for each charge.
    expect($quote->refresh()->status)->toBe(QuoteStatus::Paid)
        ->and($balance->refresh()->status)->toBe(PaymentStatus::Paid)
        ->and($balance->amount_centavos)->toBe(75_025)
        ->and(timelineCount($quote, QuoteEventType::PaymentPaid))->toBe(2)
        ->and(peyFakeFor($worker)->callsTo('codi.createPushNotification'))->toHaveCount(2)
        ->and(peyFakeFor($worker)->callsTo('transactions.get'))->toHaveCount(2);

    // Both keep the receipt: it shows the two payments and no phone.
    $page->click('Ver recibo')
        ->assertPathIs('/r/'.$quote->receipt_token)
        ->assertSee('✓ Anticipo pagado')
        ->assertSee('✓ Saldo pagado')
        ->assertSee('$1,500.50')
        ->assertDontSee('9876')
        ->assertNoJavaScriptErrors()
        ->assertScript(FITS_THE_SCREEN);

    $this->actingAs($worker)->visit('/quotes/'.$quote->token)->on()->galaxyS22()
        ->assertSee('Pagada')
        ->assertSee('Tu cliente pagó')
        ->assertNoJavaScriptErrors()
        ->assertScript(FITS_THE_SCREEN);
});

it('says on a phone that fake mode is not real, without breaking the page', function (Closure $uri): void {
    config(['jale.pey_mode' => 'fake']);
    $quote = Quote::factory()->for(plumberWhoCharges(), 'worker')->accepted()->create();

    $page = $this->actingAs($quote->worker)->visit($uri($quote))->withUserAgent(PHONE_BROWSER)->on()->galaxyS22();

    $page->assertSee('Modo de prueba: los cobros no son reales y no se mueve dinero.')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs()
        ->assertScript(FITS_THE_SCREEN);

    expect($page->script(SHORT_CONTROLS))->toBe([]);
})->with([
    'the client\'s quote' => [fn (Quote $quote): string => '/q/'.$quote->token],
    'the receipt' => [fn (Quote $quote): string => '/r/'.$quote->receipt_token],
    'the worker\'s quote' => [fn (Quote $quote): string => '/quotes/'.$quote->token],
]);

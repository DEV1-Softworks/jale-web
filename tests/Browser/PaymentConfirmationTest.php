<?php

declare(strict_types=1);

use App\Enums\PaymentStatus;
use App\Enums\QuoteStatus;
use App\Models\Payment;
use App\Models\PeyConnection;
use App\Models\Quote;
use Dev1\Pey\Laravel\Facades\Pey;
use Dev1\Pey\Laravel\Testing\InteractsWithPey;

// A payment confirmed with Pey, as the client and the worker see it happen
// on a phone 360 px wide, without touching the page.

uses(InteractsWithPey::class);

/**
 * A quote María accepted, of a plumber whose Pey account is connected.
 */
function quoteWaitingForTheDeposit(): Quote
{
    $worker = plumber();
    PeyConnection::factory()->for($worker, 'worker')->create();

    return Quote::factory()->for($worker, 'worker')->accepted()->create(['title' => 'Instalación de boiler']);
}

beforeEach(function (): void {
    Pey::fake();
});

it('turns the client\'s page to paid by itself once Pey confirms the payment', function (): void {
    $quote = quoteWaitingForTheDeposit();

    $page = $this->visit('/q/'.$quote->token)->withUserAgent(PHONE_BROWSER)->on()->galaxyS22();

    $page->submit()->assertSee('Enviamos el cobro al celular 33 •••• ••32.');

    // The client approves the charge in their bank's app, and Pey calls the
    // worker's address.
    $payment = $quote->payments()->sole();
    $paid = peyFakeFor($quote->worker)->simulatePushNotificationPayment((string) $payment->pey_transaction_id);

    $this->postPeyWebhook($paid, tenant: $quote->worker->ulid)->assertOk();

    expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
        ->and($quote->refresh()->status)->toBe(QuoteStatus::DepositPaid);

    $page->wait(5)
        ->assertSee('Estado: Anticipo pagado')
        ->assertSee('✓ Anticipo pagado')
        ->assertSee('El saldo de $750.00 se paga al terminar el trabajo')
        ->assertDontSee('Tiempo para pagar')
        ->assertDontSee('¿Cómo quieres pagar?')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs()
        ->assertScript(FITS_THE_SCREEN)
        // Nothing is left to wait for: the page runs no script any more.
        ->assertScript('document.querySelectorAll("script").length', 0);

    expect($page->script(SHORT_CONTROLS))->toBe([]);
});

it('shows the worker the payment the moment it is confirmed, and counts it as seen', function (): void {
    $quote = quoteWaitingForTheDeposit();
    $payment = Payment::factory()->for($quote)->create();

    $page = $this->actingAs($quote->worker)->visit('/quotes/'.$quote->token)->on()->galaxyS22();

    $page->assertSee('Esperando el pago')->assertDontSee('Tu cliente pagó');

    $payment->forceFill(['status' => PaymentStatus::Paid, 'paid_centavos' => 750_00, 'paid_at' => now()])->save();
    $quote->forceFill(['status' => QuoteStatus::DepositPaid])->save();

    $page->wait(5)
        ->assertSee('Anticipo pagado')
        ->assertSee('Pago nuevo')
        ->assertSee('Pedir el saldo por WhatsApp')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs()
        ->assertScript(FITS_THE_SCREEN);

    expect($page->script(SHORT_CONTROLS))->toBe([])
        ->and($payment->refresh()->seen_at)->not->toBeNull();
});

it('tells the worker about a new payment on the first page they open', function (): void {
    $quote = quoteWaitingForTheDeposit();
    $quote->forceFill(['status' => QuoteStatus::DepositPaid])->save();
    Payment::factory()->for($quote)->paid()->create();

    $page = $this->actingAs($quote->worker)->visit('/dashboard')->on()->galaxyS22();

    $page->assertSee('Tienes 1 pago nuevo')
        ->assertNoJavaScriptErrors()
        ->assertScript(FITS_THE_SCREEN);

    expect($page->script(SHORT_CONTROLS))->toBe([]);

    // The number sits next to the menu button, and inside the menu.
    $page->assertScript('document.querySelector("[data-new-payments]").textContent.replace(/\s+/g, " ").trim()', '1 pago nuevo')
        ->click('[aria-label="Menú"]')
        ->assertScript(FITS_THE_SCREEN);

    expect($page->script(SHORT_CONTROLS))->toBe([]);

    $page->click('Ver mis cotizaciones')
        ->assertSee('Pago nuevo')
        ->assertScript(FITS_THE_SCREEN);

    expect($page->script(SHORT_CONTROLS))->toBe([]);
});

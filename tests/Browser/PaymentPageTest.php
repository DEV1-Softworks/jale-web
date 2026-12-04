<?php

declare(strict_types=1);

use App\Enums\PaymentPhase;
use App\Enums\QuoteStatus;
use App\Models\Payment;
use App\Models\PeyConnection;
use App\Models\Quote;
use App\Models\User;
use Dev1\Pey\Laravel\Facades\Pey;

// Paying from the quote's public page, on a phone 360 px wide: the countdown
// and the page that refreshes itself are the only JavaScript a client runs.

/** What the countdown of the first charge on the page shows. */
const COUNTDOWN = 'document.querySelector("[x-data=countdown] span").textContent.trim()';

/** Counts the questions the page asks the server from now on. */
const COUNT_QUESTIONS = <<<'JS'
    (() => {
        const ask = window.fetch;
        window.questions = 0;
        window.fetch = (...args) => { window.questions++; return ask(...args); };

        return true;
    })()
    JS;

/** Tells the page its tab went to the background, or came back. */
function tabHidden(bool $hidden): string
{
    $value = $hidden ? 'true' : 'false';

    return <<<JS
        (() => {
            Object.defineProperty(document, 'hidden', { configurable: true, get: () => {$value} });
            document.dispatchEvent(new Event('visibilitychange'));

            return document.hidden;
        })()
        JS;
}

/**
 * A quote María accepted, of a plumber whose Pey account is connected.
 */
function quoteToPay(): Quote
{
    $worker = plumber();
    PeyConnection::factory()->for($worker, 'worker')->create();

    return Quote::factory()->for($worker, 'worker')->accepted()->create(['title' => 'Instalación de boiler']);
}

beforeEach(function (): void {
    Pey::fake();
});

it('lets a client ask for the deposit on their phone and counts the time down', function (): void {
    $quote = quoteToPay();

    $page = $this->visit('/q/'.$quote->token)->withUserAgent(PHONE_BROWSER)->on()->galaxyS22();

    // Nothing runs before a charge exists.
    $page->assertSee('¿Cómo quieres pagar?')
        ->assertScript('document.querySelectorAll("script").length', 0)
        ->assertScript('document.querySelector("#method-push").checked')
        ->assertScript(FITS_THE_SCREEN);

    expect($page->script(SHORT_CONTROLS))->toBe([]);

    $page->submit()
        ->assertSee('Enviamos el cobro al celular 33 •••• ••32.')
        ->assertSee('Paga una sola vez.')
        ->assertFragmentIs('pago')
        ->wait(1.2)
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs()
        ->assertScript(FITS_THE_SCREEN);

    // The countdown started from the six minutes the server gave it.
    expect($page->script(COUNTDOWN))->toMatch('/^5:5\d$/')
        ->and($page->script(SHORT_CONTROLS))->toBe([])
        ->and(peyFakeFor($quote->worker)->callsTo('codi.createPushNotification'))->toHaveCount(1);

    // One small script, and still nothing to install.
    $page->assertScript('document.querySelectorAll("script").length', 1)
        ->assertScript('document.querySelector("link[rel=manifest]") === null')
        ->assertScript('navigator.serviceWorker.getRegistrations().then((all) => all.length)', 0);
});

it('shows a QR code the policy lets load, and lets the client switch to it', function (): void {
    $quote = quoteToPay();

    $page = $this->visit('/q/'.$quote->token)->withUserAgent(PHONE_BROWSER)->on()->galaxyS22();

    $page->submit()
        ->assertSee('Enviamos el cobro al celular')
        ->assertSee('¿No puedes pagar así? Prueba de otra forma:')
        ->click('Código QR')
        ->assertSee('Escanéalo con la app de tu banco')
        ->assertSee('Enviamos el cobro al celular')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs()
        ->assertScript(FITS_THE_SCREEN)
        // The image was decoded, 240 px wide, inside a screen of 360.
        ->assertScript('document.querySelector("#pago img").naturalWidth > 0')
        ->assertScript('document.querySelector("#pago img").getBoundingClientRect().width', 240)
        // Two charges wait; only the way not used yet is still offered.
        ->assertScript('document.querySelectorAll("[x-data=countdown]").length', 2)
        ->assertScript('[...document.querySelectorAll("#pago form button")].map((button) => button.textContent.trim())', ['Enlace de pago']);

    expect($page->script(SHORT_CONTROLS))->toBe([])
        ->and($quote->payments()->count())->toBe(2)
        ->and(peyFakeFor($quote->worker)->recordedCalls())->toHaveCount(2);
});

it('offers the QR code first on a computer', function (): void {
    $quote = quoteToPay();

    $page = $this->visit('/q/'.$quote->token)->on()->desktop();

    $page->assertScript('document.querySelector("#method-qr").checked')
        ->submit()
        ->assertSee('Escanéalo con la app de tu banco')
        ->assertScript('document.querySelector("#pago img").naturalWidth > 0')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();

    expect(peyFakeFor($quote->worker)->callsTo('codi.createQr'))->toHaveCount(1);
});

it('refreshes by itself when the state changes, asks nothing while hidden, and then stops', function (): void {
    $quote = quoteToPay();
    $payment = Payment::factory()->for($quote)->create();

    $page = $this->visit('/q/'.$quote->token)->on()->galaxyS22();

    $page->assertSee('Enviamos el cobro al celular');
    $page->script(COUNT_QUESTIONS);

    // Every 4 seconds while the tab is in front.
    $page->wait(4.6)->assertScript('window.questions', 1);

    // Not while it is in the background.
    $page->script(tabHidden(true));
    $page->wait(4.6)->assertScript('window.questions', 1);

    // What the confirmation with Pey will do, in another feature: the quote
    // advances. The page notices as soon as it is in front again.
    $payment->forceFill(['status' => 'paid', 'paid_at' => now()])->save();
    $quote->forceFill(['status' => QuoteStatus::DepositPaid])->save();

    $page->script(tabHidden(false));

    $page->wait(1.5)
        ->assertSee('Estado: Anticipo pagado')
        ->assertDontSee('Tiempo para pagar')
        ->assertNoJavaScriptErrors()
        // A final state: the new page has no script, so nothing asks any more.
        ->assertScript('document.querySelectorAll("script").length', 0);
});

it('asks the server again when the time to pay runs out', function (): void {
    $quote = quoteToPay();
    Payment::factory()->for($quote)->create(['expires_at' => now()->addSeconds(3)]);

    $page = $this->visit('/q/'.$quote->token)->on()->galaxyS22();

    $page->assertSee('Tiempo para pagar:')
        ->wait(6)
        ->assertSee('El cobro anterior venció sin pagarse. Pide otro cuando estés listo.')
        ->assertSee('¿Cómo quieres pagar?')
        ->assertNoJavaScriptErrors()
        ->assertScript('document.querySelectorAll("script").length', 0);

    expect($quote->payments()->sole()->phase())->toBe(PaymentPhase::Lapsed);
});

it('shows the worker a charge the moment the client asks for it', function (): void {
    $quote = quoteToPay();

    $page = $this->actingAs($quote->worker)->visit('/quotes/'.$quote->token)->on()->galaxyS22();

    $page->assertSee('Tu cliente paga el anticipo de $750.00 desde su enlace.')
        ->assertDontSee('Esperando el pago');

    Payment::factory()->for($quote)->qr()->create();

    $page->wait(5)
        ->assertSee('Esperando el pago')
        ->assertSee('Anticipo · $750.00')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs()
        ->assertScript(FITS_THE_SCREEN);

    expect($page->script(SHORT_CONTROLS))->toBe([]);
});

it('never shows another worker a quote\'s state', function (): void {
    $quote = quoteToPay();

    $page = $this->actingAs(User::factory()->create())->visit('/dashboard')->on()->galaxyS22();

    expect($page->script('fetch("/quotes/'.$quote->token.'/status", { headers: { Accept: "application/json" } }).then((response) => response.status)'))->toBe(404);
});

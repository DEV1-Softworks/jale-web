<?php

declare(strict_types=1);

use App\Enums\QuoteStatus;
use App\Models\Payment;
use App\Models\Quote;

// What a client sees after opening a link from WhatsApp, on a phone 360 px wide.

it('lets a client read and accept a quote', function (): void {
    $quote = Quote::factory()->for(plumber(), 'worker')->sent()->create([
        'title' => 'Instalación de boiler',
        'client_name' => 'Pedro Gómez',
    ]);

    $page = $this->visit('/q/'.$quote->token)->on()->galaxyS22();

    $page->assertSee('Instalación de boiler')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs()
        ->assertScript(FITS_THE_SCREEN);

    // A phone that is too short: the answer is in Spanish, keeps what was
    // typed and comes back to the form.
    $page->fill('phone', '33 12')
        ->check('privacy')
        ->submit()
        ->assertSee('El teléfono debe tener 10 dígitos.')
        ->assertValue('phone', '33 12')
        ->assertFragmentIs('aceptar');

    $page->fill('phone', '33 1234 5678')
        ->check('privacy')
        ->submit()
        ->assertSee('Listo, aceptaste la cotización.')
        ->assertSee('33 •••• ••78')
        ->assertNotPresent('form')
        ->assertNoJavaScriptErrors();

    expect($quote->refresh()->status)->toBe(QuoteStatus::Accepted)
        ->and($quote->accepted_phone)->toBe('3312345678');
});

it('shows a client page that fits the screen, with no script and nothing to install', function (Closure $uri): void {
    $page = $this->visit($uri())->on()->galaxyS22();

    $page->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs()
        ->assertScript(FITS_THE_SCREEN)
        ->assertScript('document.querySelectorAll("script").length', 0)
        ->assertScript('document.querySelector("link[rel=manifest]") === null')
        ->assertScript('navigator.serviceWorker.getRegistrations().then((all) => all.length)', 0);
})->with([
    'the worker\'s public page' => [fn (): string => '/t/'.plumber()->slug],
    'a quote' => [fn (): string => '/q/'.Quote::factory()->for(plumber(), 'worker')->sent()->create()->token],
    'a receipt' => [fn (): string => '/r/'.Quote::factory()->for(plumber(), 'worker')->accepted()->create()->receipt_token],
    'the privacy notice' => [fn (): string => '/privacidad'],
    'the offline page' => [fn (): string => '/offline'],
]);

it('shows our own page, styled, for a link that does not exist', function (): void {
    $page = $this->visit('/q/01jabcdefghjkmnpqrstvwxyz0')->on()->galaxyS22();

    // The framework's own error page has an inline style that the policy
    // blocks: ours must come with the stylesheet, so its button is dark.
    $page->assertSee('Ir al inicio')
        ->assertNoJavaScriptErrors()
        ->assertScript(FITS_THE_SCREEN)
        ->assertScript('getComputedStyle(document.querySelector("main a")).backgroundColor', 'rgb(31, 41, 55)');
});

it('takes the client from an accepted quote to its receipt, which fits a phone', function (): void {
    $quote = Quote::factory()->for(plumber(), 'worker')->accepted()->create(['status' => QuoteStatus::DepositPaid]);
    Payment::factory()->for($quote)->paid()->create();

    $page = $this->visit('/q/'.$quote->token)->on()->galaxyS22();

    $page->click('Ver recibo')
        ->assertPathIs('/r/'.$quote->receipt_token)
        ->assertSee('Recibo · Folio')
        ->assertSee('✓ Anticipo pagado')
        ->assertSee('Transacción en Pey:')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs()
        ->assertScript(FITS_THE_SCREEN)
        ->assertScript('document.querySelectorAll("script").length', 0);

    expect($page->script(SHORT_CONTROLS))->toBe([]);
});

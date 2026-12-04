<?php

declare(strict_types=1);

use App\Models\Quote;

// The parts of the worker's app that only work with JavaScript. Alpine runs
// in its CSP build, under a policy with no 'unsafe-eval': an expression that
// build cannot parse fails here, as a console error or a control that does
// nothing.

/** The links of the phone menu that can be seen, by their text. */
const VISIBLE_MENU_LINKS = '[...document.querySelectorAll("nav a")].filter((a) => a.offsetParent !== null).map((a) => a.textContent.trim()).filter(Boolean)';

/** Whether the dialog shows. It is fixed to the screen, so offsetParent says nothing. */
const DIALOG_SHOWS = 'getComputedStyle(document.querySelector("[x-data=modal]")).display !== "none"';

/** Presses a key on whatever has the focus, and says whether the focus is still inside the modal. */
function pressInModal(string $key): string
{
    return <<<JS
        (() => {
            document.activeElement.dispatchEvent(new KeyboardEvent('keydown', { key: '{$key}', bubbles: true, cancelable: true }));

            return document.activeElement.closest('[x-data="modal"]') !== null;
        })()
        JS;
}

it('signs a worker in through the form', function (): void {
    plumber();

    $page = $this->visit('/login')->on()->galaxyS22();

    $page->fill('email', 'juan@example.com')
        ->fill('password', 'password')
        ->click('[action$="/login"] [type="submit"]')
        ->assertPathIs('/dashboard')
        ->assertSee('Cotizaciones')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs()
        ->assertScript(FITS_THE_SCREEN);
});

it('opens and closes the menu, and says so to a screen reader', function (): void {
    $page = $this->actingAs(plumber())->visit('/dashboard')->on()->galaxyS22();

    $page->assertAttribute('[aria-label="Menú"]', 'aria-expanded', 'false');
    expect($page->script(VISIBLE_MENU_LINKS))->not->toContain('Solicitudes');

    $page->click('[aria-label="Menú"]')
        ->assertAttribute('[aria-label="Menú"]', 'aria-expanded', 'true');
    expect($page->script(VISIBLE_MENU_LINKS))->toContain('Cotizaciones', 'Solicitudes');

    $page->click('[aria-label="Menú"]')
        ->assertAttribute('[aria-label="Menú"]', 'aria-expanded', 'false');
    expect($page->script(VISIBLE_MENU_LINKS))->not->toContain('Solicitudes');

    $page->assertNoJavaScriptErrors()->assertNoConsoleLogs();
});

it('previews the totals while a quote is typed, and the server saves the same amounts', function (): void {
    $worker = plumber();

    $page = $this->actingAs($worker)->visit('/quotes/create')->on()->galaxyS22();

    $page->fill('title', 'Cambio de llave')
        ->fill('client_name', 'Laura Díaz')
        ->fill('client_phone', '5511112222')
        ->fill('item-0-description', 'Mano de obra')
        ->fill('item-0-unit_price', '1,000.50')
        ->click('[x-on\:click="add()"]')
        ->fill('item-1-description', 'Llave mezcladora')
        ->fill('item-1-quantity', '2')
        ->fill('item-1-unit_price', '250')
        ->assertSee('$1,500.50')
        ->assertSee('$750.25')
        ->assertScript(FITS_THE_SCREEN)
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();

    $page->click('[action$="/quotes"] [type="submit"]')
        ->assertSee('Cambio de llave')
        ->assertSee('$1,500.50')
        ->assertSee('$750.25')
        ->assertScript(FITS_THE_SCREEN);

    // The browser only showed a preview: these are the server's centavos.
    $quote = Quote::query()->whereBelongsTo($worker, 'worker')->sole();

    expect($quote->total_centavos)->toBe(150_050)
        ->and($quote->deposit_centavos)->toBe(75_025)
        ->and($quote->balance_centavos)->toBe(75_025)
        ->and($quote->items()->count())->toBe(2);
});

it('keeps the keyboard inside the delete-account dialog and closes it with Escape', function (): void {
    $page = $this->actingAs(plumber())->visit('/profile')->on()->galaxyS22();

    $page->assertScript(DIALOG_SHOWS, false);

    // The first red button opens the dialog; the second one is inside it.
    $page->script('document.querySelector("button.bg-red-600").click()');
    $page->wait(0.5)
        ->assertScript(DIALOG_SHOWS)
        ->assertScript('document.activeElement.id', 'password')
        ->assertScript('document.body.classList.contains("overflow-y-hidden")');

    foreach (range(1, 6) as $press) {
        expect($page->script(pressInModal('Tab')))->toBeTrue("Tab number {$press} left the dialog");
    }

    $page->script(pressInModal('Escape'));
    $page->wait(0.5)
        ->assertScript(DIALOG_SHOWS, false)
        ->assertScript('document.body.classList.contains("overflow-y-hidden")', false)
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

it('shows "Guardado." after saving the profile and hides it again', function (): void {
    $page = $this->actingAs(plumber())->visit('/profile')->on()->galaxyS22();

    $page->click('[action$="/profile"]:not(.p-6) [type="submit"]')
        ->assertSee('Guardado.')
        ->wait(3)
        ->assertScript('getComputedStyle(document.querySelector("[x-data=flash]")).display', 'none')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

it('opens the account menu on a wide screen and closes it on a click outside', function (): void {
    $page = $this->actingAs(plumber())->visit('/dashboard')->on()->desktop();

    $profileLinkShows = 'document.querySelector("nav [x-data] a[href$=\\"/profile\\"]").offsetParent !== null';

    $page->assertScript($profileLinkShows, false);

    $page->script('document.querySelector("nav [x-data] button").click()');
    $page->wait(0.4)->assertScript($profileLinkShows);

    $page->script('document.querySelector("main").click()');
    $page->wait(0.4)
        ->assertScript($profileLinkShows, false)
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

it('shows the page to connect a Pey account without a script error, and never submits a key here', function (): void {
    $page = $this->actingAs(plumber())->visit('/settings/pey')->on()->galaxyS22();

    $page->assertSee('Cobros con CoDi')
        ->assertAttribute('[name="api_key"]', 'type', 'password')
        ->assertAttribute('[name="webhook_secret"]', 'type', 'password')
        ->assertScript(FITS_THE_SCREEN)
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

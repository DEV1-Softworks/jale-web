<?php

declare(strict_types=1);

use App\Models\Quote;

// The service worker, the offline page and the install notice.

/** What the phone has stored, as "cache path" lines. */
const STORED_ON_THE_PHONE = <<<'JS'
    (async () => {
        const stored = [];

        for (const name of await caches.keys()) {
            for (const request of await (await caches.open(name)).keys()) {
                stored.push(`${name} ${new URL(request.url).pathname}`);
            }
        }

        return stored.sort();
    })()
    JS;

/** Resolves once the service worker is installed and controls the page. */
const SERVICE_WORKER_IN_CONTROL = <<<'JS'
    (async () => {
        await navigator.serviceWorker.ready;

        if (navigator.serviceWorker.controller === null) {
            await new Promise((resolve) => navigator.serviceWorker.addEventListener('controllerchange', resolve, { once: true }));
        }

        return true;
    })()
    JS;

/** Makes the browser offer to install, as Chrome does, counting the prompts. */
const OFFER_TO_INSTALL = <<<'JS'
    (() => {
        window.promptsShown = window.promptsShown ?? 0;

        const event = new Event('beforeinstallprompt', { cancelable: true });
        event.prompt = () => { window.promptsShown++; return Promise.resolve({ outcome: 'accepted' }); };
        window.dispatchEvent(event);

        return event.defaultPrevented;
    })()
    JS;

const NOTICE_SHOWS = 'document.querySelector("[x-data=installPrompt]").offsetParent !== null';

it('links a manifest the browser can read', function (): void {
    $page = $this->visit('/login')->on()->galaxyS22();

    $manifest = $page->script('fetch(document.querySelector("link[rel=manifest]").href).then((response) => response.json())');

    expect($manifest)->toMatchArray(['name' => 'Jale', 'start_url' => '/dashboard', 'display' => 'standalone']);
});

it('stores only the offline page and its stylesheet, whatever the worker opens', function (): void {
    $worker = plumber();
    $quote = Quote::factory()->for($worker, 'worker')->sent()->create(['client_name' => 'María López']);

    $page = $this->actingAs($worker)->visit('/dashboard')->on()->galaxyS22();

    expect($page->script(SERVICE_WORKER_IN_CONTROL))->toBeTrue();

    $stored = $page->script(STORED_ON_THE_PHONE);

    expect($stored)->toHaveCount(2)
        ->and($stored[0])->toMatch('#^jale-shell-v1 /build/assets/app-[\w-]+\.css$#')
        ->and($stored[1])->toBe('jale-shell-v1 /offline');

    $page->navigate('/quotes')
        ->navigate('/quotes/'.$quote->token)
        ->navigate('/q/'.$quote->token)
        ->navigate('/profile')
        ->assertScript('navigator.serviceWorker.controller !== null');

    expect($page->script(STORED_ON_THE_PHONE))->toBe($stored);
});

it('shows "Sin conexión" when a page cannot be fetched, and nothing about anyone', function (): void {
    $worker = plumber();
    $quote = Quote::factory()->for($worker, 'worker')->sent()->create(['client_name' => 'María López']);

    $page = $this->actingAs($worker)->visit('/dashboard')->on()->galaxyS22();

    expect($page->script(SERVICE_WORKER_IN_CONTROL))->toBeTrue();

    $page->offline()
        ->navigate('/quotes')
        ->assertSee('Sin conexión')
        ->assertPathIs('/quotes')
        ->assertDontSee('Juan Pérez')
        ->assertScript('getComputedStyle(document.querySelector("main a")).backgroundColor', 'rgb(31, 41, 55)');

    // A quote the phone has already opened is not shown from the phone either.
    $page->navigate('/q/'.$quote->token)
        ->assertSee('Sin conexión')
        ->assertDontSee('María López');

    // "Reintentar" asks for the same page again.
    $page->click('Reintentar')
        ->assertSee('Sin conexión');

    $page->online()
        ->click('Reintentar')
        ->assertSee('María López')
        ->assertDontSee('Sin conexión')
        ->assertPathIs('/q/'.$quote->token);
});

it('offers to install only when the browser does, and asks it once', function (): void {
    $page = $this->actingAs(plumber())->visit('/dashboard')->on()->galaxyS22();

    $page->assertScript(NOTICE_SHOWS, false);

    // The app keeps the browser's own banner from showing, and shows its notice.
    expect($page->script(OFFER_TO_INSTALL))->toBeTrue();

    $page->assertSee('Instala Jale en tu celular')
        ->assertScript(NOTICE_SHOWS)
        ->assertScript(FITS_THE_SCREEN)
        ->click('Instalar')
        ->assertScript(NOTICE_SHOWS, false)
        ->assertScript('window.promptsShown', 1)
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

it('stops offering after "Ahora no", also on the next visit', function (): void {
    $page = $this->actingAs(plumber())->visit('/dashboard')->on()->galaxyS22();

    $page->script(OFFER_TO_INSTALL);
    $page->assertScript(NOTICE_SHOWS)
        ->click('Ahora no')
        ->assertScript(NOTICE_SHOWS, false);

    $page->refresh();
    $page->script(OFFER_TO_INSTALL);
    $page->wait(0.3)
        ->assertScript(NOTICE_SHOWS, false)
        ->assertScript('window.promptsShown', 0);
});

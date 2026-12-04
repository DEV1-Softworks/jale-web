<?php

declare(strict_types=1);

use App\Models\Quote;

// The rule is 44 px for anything a finger has to hit. These measure the real
// height of every link, button and field on a phone 360 px wide.

it('has no control shorter than 44 px on a page anyone can open', function (Closure $uri): void {
    $page = $this->visit($uri())->on()->galaxyS22();

    expect($page->script(SHORT_CONTROLS))->toBe([]);
})->with([
    'the landing page' => [fn (): string => '/'],
    'sign in' => [fn (): string => '/login'],
    'register' => [fn (): string => '/register'],
    'forgot password' => [fn (): string => '/forgot-password'],
    'the privacy notice' => [fn (): string => '/privacidad'],
    'the offline page' => [fn (): string => '/offline'],
    'a worker\'s public page' => [fn (): string => '/t/'.plumber()->slug],
    'a quote' => [fn (): string => '/q/'.Quote::factory()->for(plumber(), 'worker')->sent()->create()->token],
]);

it('has no control shorter than 44 px on a page of the worker\'s app', function (Closure $uri): void {
    $worker = plumber();

    $page = $this->actingAs($worker)->visit($uri($worker))->on()->galaxyS22();

    expect($page->script(SHORT_CONTROLS))->toBe([]);

    // And with the menu open.
    $page->click('[aria-label="Menú"]')
        ->assertAttribute('[aria-label="Menú"]', 'aria-expanded', 'true');

    expect($page->script(SHORT_CONTROLS))->toBe([]);
})->with([
    'home' => [fn (): string => '/dashboard'],
    'quotes' => [fn (): string => '/quotes'],
    'a new quote' => [fn (): string => '/quotes/create'],
    'a sent quote' => [fn ($worker): string => '/quotes/'.Quote::factory()->for($worker, 'worker')->sent()->create()->token],
    'a draft being edited' => [fn ($worker): string => '/quotes/'.Quote::factory()->for($worker, 'worker')->create()->token.'/edit'],
    'requests' => [fn (): string => '/leads'],
    'profile' => [fn (): string => '/profile'],
    'charges with CoDi' => [fn (): string => '/settings/pey'],
]);

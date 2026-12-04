<?php

declare(strict_types=1);

use App\Http\Middleware\SecurityHeaders;
use App\Models\Quote;

/**
 * @return array<string, mixed>
 */
function webManifest(): array
{
    $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

    expect($manifest)->toBeArray();

    return $manifest;
}

it('describes an app that opens on the worker\'s home, in Spanish', function (): void {
    expect(webManifest())
        ->toMatchArray([
            'name' => 'Jale',
            'short_name' => 'Jale',
            'lang' => 'es-MX',
            'start_url' => '/dashboard',
            'scope' => '/',
            'display' => 'standalone',
        ])
        ->and(webManifest()['description'])->toContain('cobra con CoDi')
        ->not->toContain('Pey')
        ->not->toContain('Banco de México');
});

it('ships every icon the manifest names, in the size it declares', function (): void {
    $icons = collect(webManifest()['icons']);

    expect($icons->where('purpose', 'any')->pluck('sizes')->all())->toContain('192x192', '512x512')
        ->and($icons->where('purpose', 'maskable')->pluck('sizes')->all())->toContain('512x512');

    $icons->each(function (array $icon): void {
        $size = getimagesize(public_path($icon['src']));

        expect($size)->toBeArray()
            ->and($size[0].'x'.$size[1])->toBe($icon['sizes'])
            ->and($size['mime'])->toBe($icon['type']);
    });
});

it('ships the icons the pages link', function (string $file, string $mime, int $width): void {
    $size = getimagesize(public_path($file));

    expect($size)->toBeArray()
        ->and($size['mime'])->toBe($mime)
        ->and($size[0])->toBe($width)
        ->and($size[1])->toBe($width);
})->with([
    ['favicon.ico', 'image/vnd.microsoft.icon', 32],
    ['icons/apple-touch-icon.png', 'image/png', 180],
]);

it('links the manifest and the icons on the pages a worker uses', function (string $uri): void {
    $this->get($uri)
        ->assertOk()
        ->assertSee('<link rel="manifest" href="'.asset('manifest.webmanifest').'">', escape: false)
        ->assertSee('<link rel="apple-touch-icon" href="'.asset('icons/apple-touch-icon.png').'">', escape: false)
        ->assertSee('<meta name="theme-color" content="#1f2937">', escape: false);
})->with(['/', '/login', '/register']);

it('offers a signed-in worker to install the app', function (): void {
    $this->actingAs(plumber())
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('rel="manifest"', escape: false)
        ->assertSee('x-data="installPrompt"', escape: false)
        ->assertSee('Instala Jale en tu celular')
        ->assertSee('Ahora no');
});

it('offers a client nothing to install and loads no script for them', function (Closure $uri): void {
    $html = $this->get($uri())->assertOk()->getContent();

    expect($html)
        ->toContain('rel="icon"')
        ->not->toContain('rel="manifest"')
        ->not->toContain('<script')
        ->not->toContain('sw.js');
})->with([
    'the worker\'s public page' => [fn (): string => '/t/'.plumber()->slug],
    'a quote' => [fn (): string => '/q/'.Quote::factory()->for(plumber(), 'worker')->sent()->create()->token],
    'the privacy notice' => [fn (): string => '/privacidad'],
    'the offline page' => [fn (): string => '/offline'],
]);

it('shows a page in Spanish when there is no connection', function (): void {
    $this->get('/offline')
        ->assertOk()
        ->assertSee('Sin conexión')
        ->assertSee('Revisa tu internet y vuelve a intentar.')
        ->assertSee('Reintentar')
        ->assertSee('<meta name="robots" content="noindex, nofollow">', escape: false)
        ->assertHeader('Content-Security-Policy', SecurityHeaders::CONTENT_SECURITY_POLICY);
});

it('says nothing about the worker on the offline page, which is stored on the phone', function (): void {
    $worker = plumber();

    $html = $this->actingAs($worker)->get('/offline')->assertOk()->getContent();

    expect($html)
        ->not->toContain($worker->name)
        ->not->toContain($worker->email)
        ->not->toContain((string) $worker->slug)
        ->not->toContain('csrf')
        ->not->toContain('<form');
});

it('serves the service worker from the root, so it covers every page', function (): void {
    expect(public_path('sw.js'))->toBeFile();
});

it('stores nothing but the offline page and its stylesheet', function (): void {
    $worker = (string) file_get_contents(public_path('sw.js'));

    // Every write to the cache, and what it writes.
    preg_match_all('/cache\.(?:put|add|addAll)\(([^)]*)\)/', $worker, $writes);

    expect($writes[1])->toBe(['stylesheets', 'OFFLINE_URL, response'])
        ->and($worker)->toContain("const OFFLINE_URL = '/offline';")
        ->toContain("if (request.method !== 'GET') {");
});

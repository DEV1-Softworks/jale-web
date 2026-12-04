<?php

declare(strict_types=1);

use App\Http\Middleware\SecurityHeaders;
use App\Models\User;

it('sends the security headers on every response', function (string $uri, int $status): void {
    $this->get($uri)
        ->assertStatus($status)
        ->assertHeader('Content-Security-Policy', SecurityHeaders::CONTENT_SECURITY_POLICY)
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'same-origin')
        ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
})->with([
    'the landing page' => ['/', 200],
    'a form' => ['/login', 200],
    'the health check' => ['/up', 200],
    'a redirect to sign in' => ['/dashboard', 302],
    'a page that does not exist' => ['/no-such-page', 404],
]);

it('forbids framing, inline code and every other origin', function (): void {
    expect(SecurityHeaders::CONTENT_SECURITY_POLICY)
        ->toContain("default-src 'self'")
        ->toContain("frame-ancestors 'none'")
        ->toContain("object-src 'none'")
        ->toContain("form-action 'self' https://wa.me;")
        ->toContain("script-src 'self';")
        ->not->toContain('unsafe-inline')
        ->not->toContain('unsafe-eval')
        ->not->toContain('*');

    // The only other origin anywhere in the policy is WhatsApp, for forms.
    expect(substr_count(SecurityHeaders::CONTENT_SECURITY_POLICY, 'http'))->toBe(1);
});

it('sends HSTS only in production over HTTPS', function (string $environment, string $url, bool $expected): void {
    $this->app->detectEnvironment(fn (): string => $environment);

    $response = $this->get($url);

    $expected
        ? $response->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains')
        : $response->assertHeaderMissing('Strict-Transport-Security');
})->with([
    'production over HTTPS' => ['production', 'https://localhost/login', true],
    'production over HTTP' => ['production', 'http://localhost/login', false],
    'local over HTTPS' => ['local', 'https://localhost/login', false],
]);

it('renders no inline script, style or event handler the policy would block', function (string $uri): void {
    $html = $this->actingAs(User::factory()->create())->get($uri)->assertOk()->getContent();

    expect($html)
        ->not->toMatch('/\son[a-z]+\s*=\s*["\']/i')
        ->not->toMatch('/\sstyle\s*=/i')
        ->not->toMatch('/<style\b/i')
        ->not->toMatch('/<script(?![^>]*\ssrc=)[^>]*>/i')
        ->not->toContain('javascript:');
})->with(['/', '/dashboard', '/profile', '/leads', '/quotes', '/quotes/create', '/settings/pey']);

it('renders no inline code on the pages a guest sees', function (string $uri): void {
    $html = $this->get($uri)->assertOk()->getContent();

    expect($html)
        ->not->toMatch('/\son[a-z]+\s*=\s*["\']/i')
        ->not->toMatch('/\sstyle\s*=/i')
        ->not->toMatch('/<style\b/i')
        ->not->toMatch('/<script(?![^>]*\ssrc=)[^>]*>/i');
})->with(['/', '/login', '/register', '/forgot-password', '/privacidad']);

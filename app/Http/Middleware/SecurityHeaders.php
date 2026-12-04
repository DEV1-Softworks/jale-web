<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers for every response, including errors and the health check.
 *
 * The policy allows this origin only: no CDN, no web font, no inline script,
 * no inline style and no inline event handler. 'unsafe-eval' is there for
 * Alpine's standard build, which compiles the expressions written in Blade.
 *
 * The one other origin is https://wa.me in form-action: "Enviar por WhatsApp"
 * is a form whose answer redirects there, and Chrome checks that redirect.
 */
final class SecurityHeaders
{
    public const CONTENT_SECURITY_POLICY = "default-src 'self'; "
        ."script-src 'self' 'unsafe-eval'; "
        ."style-src 'self'; "
        ."img-src 'self' data:; "
        ."font-src 'self'; "
        ."connect-src 'self'; "
        ."form-action 'self' https://wa.me; "
        ."base-uri 'self'; "
        ."object-src 'none'; "
        ."frame-ancestors 'none'";

    public function __construct(private readonly Application $app) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), geolocation=(), microphone=()');

        if ($this->sendsPolicy($response)) {
            $response->headers->set('Content-Security-Policy', self::CONTENT_SECURITY_POLICY);
        }

        if ($this->app->environment('production') && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    /**
     * Two development tools cannot work under the policy, and neither exists
     * in production: the Vite dev server (another origin) and the debug error
     * page (inline scripts and styles).
     */
    private function sendsPolicy(Response $response): bool
    {
        if ($this->app->environment('local') && Vite::isRunningHot()) {
            return false;
        }

        return ! ($this->app->hasDebugModeEnabled() === true && $response->isServerError());
    }
}

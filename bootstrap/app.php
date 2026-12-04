<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureWorkerIsOnboarded;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Global, so errors and the health check carry the headers too.
        $middleware->append(SecurityHeaders::class);
        $middleware->alias(['onboarded' => EnsureWorkerIsOnboarded::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A worker's Pey credentials and CLABE are never sent back to a
        // form after a validation error.
        $exceptions->dontFlash(['api_key', 'webhook_secret', 'clabe']);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // A client reads a quote for a while and then taps a button (accept,
        // pay): by then the form's token may have expired. Send them back to the
        // page, with a new token, instead of a "Page Expired" error.
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419 || ! $request->is('q/*/aceptar', 'q/*/pagos', 't/*/solicitudes')) {
                return null;
            }

            return redirect()
                ->to('/'.Str::beforeLast($request->path(), '/'))
                ->with('error', __('The page expired while you were reading it. Try again.'));
        });
    })->create();

<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A worker who has not filled in their trade, zone and public link yet is
 * sent to do it before using the rest of the app.
 */
final class EnsureWorkerIsOnboarded
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->isOnboarded()) {
            return redirect()->route('onboarding.show');
        }

        return $next($request);
    }
}

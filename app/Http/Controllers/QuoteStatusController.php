<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Quote;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * What the worker's quote page asks every few seconds: has anything changed?
 */
final class QuoteStatusController extends Controller
{
    public function __invoke(Quote $quote): JsonResponse
    {
        Gate::authorize('view', $quote);

        return response()
            ->json([
                'state' => $quote->stateFingerprint(),
                'open' => $quote->awaitsTheClient(),
            ])
            ->header('Cache-Control', 'no-store, private');
    }
}

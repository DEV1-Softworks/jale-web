<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\CancelQuote;
use App\Exceptions\QuoteStateException;
use App\Models\Quote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

final class CancelQuoteController extends Controller
{
    public function __invoke(Quote $quote, CancelQuote $cancelQuote): RedirectResponse
    {
        Gate::authorize('cancel', $quote);

        try {
            $cancelQuote->handle($quote);
        } catch (QuoteStateException $e) {
            return redirect()->route('quotes.show', $quote)->with('error', $e->getMessage());
        }

        return redirect()->route('quotes.show', $quote)->with('status', 'quote-cancelled');
    }
}

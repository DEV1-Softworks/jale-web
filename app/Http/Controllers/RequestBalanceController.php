<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\RequestBalance;
use App\Exceptions\QuoteStateException;
use App\Models\Quote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * "Pedir el saldo": lets the client pay the balance and opens WhatsApp on a
 * chat with them, with the link already written.
 */
final class RequestBalanceController extends Controller
{
    public function __invoke(Quote $quote, RequestBalance $requestBalance): RedirectResponse
    {
        Gate::authorize('requestBalance', $quote);

        try {
            $requested = $requestBalance->handle($quote);
        } catch (QuoteStateException $e) {
            return redirect()->route('quotes.show', $quote)->with('error', $e->getMessage());
        }

        return redirect()->away($requested->balanceWhatsappUrl());
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\SendQuote;
use App\Exceptions\QuoteStateException;
use App\Models\Quote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * "Enviar por WhatsApp": marks the quote as sent and opens WhatsApp on a chat
 * with the client, with the link already written.
 */
final class SendQuoteController extends Controller
{
    public function __invoke(Quote $quote, SendQuote $sendQuote): RedirectResponse
    {
        Gate::authorize('send', $quote);

        try {
            $sent = $sendQuote->handle($quote);
        } catch (QuoteStateException $e) {
            return redirect()->route('quotes.show', $quote)->with('error', $e->getMessage());
        }

        return redirect()->away($sent->whatsappUrl());
    }
}

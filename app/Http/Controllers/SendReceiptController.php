<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Quote;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * "Enviar recibo": opens WhatsApp on a chat with the client, with the
 * receipt's link already written. The worker's page never prints the phone.
 */
final class SendReceiptController extends Controller
{
    public function __invoke(Quote $quote): RedirectResponse
    {
        Gate::authorize('sendReceipt', $quote);

        if (! $quote->hasReceipt()) {
            return redirect()
                ->route('quotes.show', $quote)
                ->with('error', Text::translate('There is no receipt until your client accepts the quote.'));
        }

        return redirect()->away($quote->receiptWhatsappUrl());
    }
}

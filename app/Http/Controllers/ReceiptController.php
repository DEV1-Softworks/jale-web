<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\Receipt;
use App\Enums\QuoteStatus;
use App\Models\Quote;
use Illuminate\Http\Response;

/**
 * The receipt of a quote: /r/{receipt_token}.
 *
 * No account and no policy: the unguessable token is the permission. The
 * route binding answers 404 for an unknown token and for a quote nobody
 * accepted. The page shows no phone number and no way back to the quote.
 */
final class ReceiptController extends Controller
{
    public function __invoke(Quote $receipt): Response
    {
        $receipt->load('items', 'worker', 'payments');

        // The page is personal: not for a shared cache and not for a search engine.
        return response()
            ->view('receipt.show', [
                'quote' => $receipt,
                'worker' => $receipt->worker,
                'receipt' => Receipt::for($receipt),
                'cancelled' => $receipt->status === QuoteStatus::Cancelled,
            ])
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}

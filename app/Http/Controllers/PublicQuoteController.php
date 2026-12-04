<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\AcceptQuote;
use App\Actions\MarkQuoteViewed;
use App\Data\PaymentPanel;
use App\Enums\PaymentStatus;
use App\Enums\QuoteStatus;
use App\Exceptions\QuoteStateException;
use App\Http\Requests\AcceptQuoteRequest;
use App\Models\Payment;
use App\Models\Quote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The page a client opens from the link the worker sent: /q/{token}.
 *
 * No account and no policy: the unguessable token is the permission. The
 * route binding answers 404 for an unknown token and for a quote the worker
 * has not sent yet.
 */
final class PublicQuoteController extends Controller
{
    /**
     * Programs that open a link to preview it. WhatsApp does it the moment
     * the worker sends the message, and that is not the client reading it.
     */
    private const PREVIEW_AGENTS = '/bot|crawl|spider|preview|whatsapp|facebookexternalhit|telegram|slack|discord|curl|wget/i';

    public function show(Request $request, Quote $publicQuote, MarkQuoteViewed $markQuoteViewed): Response
    {
        if ($this->isTheClient($request, $publicQuote)) {
            $markQuoteViewed->handle($publicQuote);
        }

        $publicQuote->load('items', 'worker.peyConnection', 'payments');

        // The page is personal: not for a shared cache and not for a search engine.
        return response()
            ->view('public-quote.show', [
                'quote' => $publicQuote,
                'worker' => $publicQuote->worker,
                'cancelled' => $publicQuote->status === QuoteStatus::Cancelled,
                'expired' => $publicQuote->hasExpiredForClient(),
                'panel' => PaymentPanel::for($publicQuote, $request->userAgent()),
                'paidPayments' => $publicQuote->payments->filter(static fn (Payment $payment): bool => $payment->status === PaymentStatus::Paid)->values(),
                'canCharge' => $publicQuote->worker?->canCharge() ?? false,
            ])
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function accept(AcceptQuoteRequest $request, Quote $publicQuote, AcceptQuote $acceptQuote): RedirectResponse
    {
        try {
            $acceptQuote->handle(
                $publicQuote,
                $request->string('name')->toString(),
                $request->string('phone')->toString(),
            );
        } catch (QuoteStateException $e) {
            return redirect()->route('public-quote.show', $publicQuote)->with('error', $e->getMessage());
        }

        return redirect()->route('public-quote.show', $publicQuote)->with('status', 'quote-accepted');
    }

    /**
     * Not the worker looking at their own quote, and not a link preview.
     */
    private function isTheClient(Request $request, Quote $quote): bool
    {
        if ($request->user()?->getAuthIdentifier() === $quote->user_id) {
            return false;
        }

        $agent = $request->userAgent() ?? '';

        return $agent !== '' && preg_match(self::PREVIEW_AGENTS, $agent) !== 1;
    }
}

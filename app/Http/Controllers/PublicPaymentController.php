<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\RequestPayment;
use App\Data\PaymentPanel;
use App\Exceptions\PaymentException;
use App\Http\Requests\RequestPaymentRequest;
use App\Models\Quote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/**
 * The client pays from the quote's public page: /q/{token}.
 *
 * No account and no policy: the unguessable token is the permission, and the
 * route binding answers 404 for an unknown one. The request chooses a method
 * and nothing else.
 */
final class PublicPaymentController extends Controller
{
    public function store(RequestPaymentRequest $request, Quote $publicQuote, RequestPayment $requestPayment): RedirectResponse
    {
        $back = redirect()->to(route('public-quote.show', $publicQuote).'#pago');

        try {
            $requestPayment->handle($publicQuote, $request->paymentMethod());
        } catch (PaymentException $e) {
            return $back->with('payment-error', $e->getMessage());
        }

        return $back;
    }

    /**
     * What the page asks every few seconds: has anything changed? It says
     * nothing about the quote itself, only a fingerprint of its state.
     */
    public function status(Quote $publicQuote): JsonResponse
    {
        return response()
            ->json([
                'state' => $publicQuote->stateFingerprint(),
                'open' => PaymentPanel::for($publicQuote)->isOpen(),
            ])
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}

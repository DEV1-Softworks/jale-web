<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The worker's home: their public link and the requests it brought.
 */
final class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $this->currentUser($request);
        $profileUrl = route('public-profile.show', $user);

        return view('dashboard', [
            'user' => $user,
            'profileUrl' => $profileUrl,
            'shareUrl' => 'https://wa.me/?text='.rawurlencode('Pídeme una cotización aquí: '.$profileUrl),
            'leadCount' => $user->leads()->count(),
            'quoteCount' => $user->quotes()->count(),
            'newPayments' => $user->newPaymentCount(),
            'canCharge' => $user->canCharge(),
            'peyRejected' => $user->peyConnection !== null && ! $user->canCharge(),
        ]);
    }
}

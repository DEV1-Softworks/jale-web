<?php

declare(strict_types=1);

use App\Http\Controllers\CancelQuoteController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\PeyConnectionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicLeadController;
use App\Http\Controllers\PublicPaymentController;
use App\Http\Controllers\PublicProfileController;
use App\Http\Controllers\PublicQuoteController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\QuoteStatusController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\RequestBalanceController;
use App\Http\Controllers\SendQuoteController;
use App\Http\Controllers\SendReceiptController;
use App\Http\Controllers\WorkerProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::view('/privacidad', 'privacy')->name('privacy');

// The page the service worker stores and shows when there is no connection.
Route::view('/offline', 'offline')->name('offline');

// Public pages a client opens from a link. No account, rate-limited, and an
// unknown slug answers 404.
Route::get('/t/{worker:slug}', [PublicProfileController::class, 'show'])
    ->middleware('throttle:public-pages')
    ->name('public-profile.show');

Route::post('/t/{worker:slug}/solicitudes', [PublicLeadController::class, 'store'])
    ->middleware('throttle:leads')
    ->name('public-profile.leads.store');

// The receipt of an accepted quote, with its own token: it shows the
// agreement and the payments, and nothing on it can change the quote.
Route::get('/r/{receipt}', ReceiptController::class)
    ->middleware('throttle:public-pages')
    ->name('receipt.show');

// The quote a client opens from WhatsApp. `publicQuote` binds by token and
// answers 404 for an unknown one and for a quote that was never sent.
Route::get('/q/{publicQuote}', [PublicQuoteController::class, 'show'])
    ->middleware('throttle:public-pages')
    ->name('public-quote.show');

Route::post('/q/{publicQuote}/aceptar', [PublicQuoteController::class, 'accept'])
    ->middleware('throttle:quote-accept')
    ->name('public-quote.accept');

// The client asks to pay, choosing only the method. A repeated request gets
// the charge that already exists.
Route::post('/q/{publicQuote}/pagos', [PublicPaymentController::class, 'store'])
    ->middleware('throttle:payment-request')
    ->name('public-quote.payments.store');

// What the page asks every 4 seconds while a charge is waiting.
Route::get('/q/{publicQuote}/pago', [PublicPaymentController::class, 'status'])
    ->middleware('throttle:payment-status')
    ->name('public-quote.payment-status');

// Pey calls this when a charge is paid: one address per worker,
// /webhooks/pey/{worker ulid}. The bridge verifies the signature with that
// worker's secret before anything reads the body, answers 404 for an unknown
// worker and 400 for a bad signature, and handles each webhook-id once. It
// is a call between servers: no session, no cookie and, by this route alone,
// no CSRF token.
Route::middleware('throttle:pey-webhooks')->group(function (): void {
    Route::peyTenantWebhooks()->withoutMiddleware('web');
});

Route::middleware('auth')->group(function () {
    Route::get('/onboarding', [OnboardingController::class, 'show'])->name('onboarding.show');
    Route::post('/onboarding', [OnboardingController::class, 'store'])->name('onboarding.store');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::put('/profile/worker', [WorkerProfileController::class, 'update'])->name('profile.worker.update');

    Route::middleware('onboarded')->group(function () {
        Route::get('/dashboard', DashboardController::class)->name('dashboard');

        Route::get('/leads', [LeadController::class, 'index'])->name('leads.index');
        Route::get('/leads/{lead}', [LeadController::class, 'show'])->name('leads.show');

        Route::get('/quotes', [QuoteController::class, 'index'])->name('quotes.index');
        Route::get('/quotes/create', [QuoteController::class, 'create'])->name('quotes.create');
        Route::post('/quotes', [QuoteController::class, 'store'])->name('quotes.store');
        Route::get('/quotes/{quote}', [QuoteController::class, 'show'])->name('quotes.show');
        Route::get('/quotes/{quote}/edit', [QuoteController::class, 'edit'])->name('quotes.edit');
        Route::put('/quotes/{quote}', [QuoteController::class, 'update'])->name('quotes.update');
        Route::post('/quotes/{quote}/send', SendQuoteController::class)->name('quotes.send');
        Route::post('/quotes/{quote}/cancel', CancelQuoteController::class)->name('quotes.cancel');
        Route::post('/quotes/{quote}/send-receipt', SendReceiptController::class)->name('quotes.send-receipt');
        Route::post('/quotes/{quote}/request-balance', RequestBalanceController::class)->name('quotes.request-balance');
        Route::get('/quotes/{quote}/status', QuoteStatusController::class)->name('quotes.status');

        Route::get('/settings/pey', [PeyConnectionController::class, 'show'])->name('pey-connection.show');
        Route::post('/settings/pey', [PeyConnectionController::class, 'store'])
            ->middleware('throttle:pey-connection')
            ->name('pey-connection.store');
        Route::post('/settings/pey/verify', [PeyConnectionController::class, 'verify'])
            ->middleware('throttle:pey-connection')
            ->name('pey-connection.verify');
    });
});

require __DIR__.'/auth.php';

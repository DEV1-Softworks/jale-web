<?php

declare(strict_types=1);

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicLeadController;
use App\Http\Controllers\PublicProfileController;
use App\Http\Controllers\WorkerProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::view('/privacidad', 'privacy')->name('privacy');

// Public pages a client opens from a link. No account, rate-limited, and an
// unknown slug answers 404.
Route::get('/t/{worker:slug}', [PublicProfileController::class, 'show'])
    ->middleware('throttle:public-pages')
    ->name('public-profile.show');

Route::post('/t/{worker:slug}/solicitudes', [PublicLeadController::class, 'store'])
    ->middleware('throttle:leads')
    ->name('public-profile.leads.store');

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
    });
});

require __DIR__.'/auth.php';

<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Trade;
use App\Http\Requests\WorkerProfileRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The one step after registering: trade, zone, phone and the public link.
 */
final class OnboardingController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $user = $this->currentUser($request);

        if ($user->isOnboarded()) {
            return redirect()->route('dashboard');
        }

        return view('onboarding.show', [
            'user' => $user,
            'trades' => Trade::cases(),
            'suggestedSlug' => User::suggestSlug($user->name),
        ]);
    }

    public function store(WorkerProfileRequest $request): RedirectResponse
    {
        $this->currentUser($request)->update($request->validated());

        return redirect()->route('dashboard')->with('status', 'onboarding-completed');
    }
}

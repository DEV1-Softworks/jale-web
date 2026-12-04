<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\WorkerProfileRequest;
use Illuminate\Http\RedirectResponse;

/**
 * A worker edits what their public page says.
 */
final class WorkerProfileController extends Controller
{
    public function update(WorkerProfileRequest $request): RedirectResponse
    {
        $this->currentUser($request)->update($request->validated());

        return redirect()->route('profile.edit')->with('status', 'worker-profile-updated');
    }
}

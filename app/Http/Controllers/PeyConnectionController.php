<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\ConnectPeyAccount;
use App\Actions\VerifyPeyConnection;
use App\Exceptions\PeyConnectionException;
use App\Http\Requests\ConnectPeyRequest;
use App\Models\PeyConnection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * A worker connects their own Pey account, so their charges are created with
 * their key and land in their account.
 */
final class PeyConnectionController extends Controller
{
    public function show(Request $request): View
    {
        $user = $this->currentUser($request);
        $connection = $user->peyConnection;

        if ($connection !== null) {
            Gate::authorize('view', $connection);
        } else {
            Gate::authorize('connect', PeyConnection::class);
        }

        return view('pey-connection.show', [
            'connection' => $connection,
            'webhookUrl' => $user->peyWebhookUrl(),
        ]);
    }

    public function store(ConnectPeyRequest $request, ConnectPeyAccount $connectPeyAccount): RedirectResponse
    {
        Gate::authorize('connect', PeyConnection::class);

        try {
            $connectPeyAccount->handle($this->currentUser($request), $request->toData());
        } catch (PeyConnectionException $e) {
            // No withInput(): what the worker typed is never sent back.
            return redirect()->route('pey-connection.show')->withErrors(['api_key' => $e->getMessage()]);
        }

        return redirect()->route('pey-connection.show')->with('status', 'pey-connected');
    }

    public function verify(Request $request, VerifyPeyConnection $verifyPeyConnection): RedirectResponse
    {
        $connection = $this->currentUser($request)->peyConnection ?? abort(404);

        Gate::authorize('verify', $connection);

        try {
            $connection = $verifyPeyConnection->handle($connection);
        } catch (PeyConnectionException $e) {
            return redirect()->route('pey-connection.show')->with('error', $e->getMessage());
        }

        return redirect()->route('pey-connection.show')
            ->with('status', $connection->isUsable() ? 'pey-verified' : 'pey-rejected');
    }
}

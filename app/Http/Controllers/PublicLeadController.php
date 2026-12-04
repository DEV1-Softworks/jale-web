<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\SubmitLead;
use App\Http\Requests\StoreLeadRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

/**
 * The "Pedir cotización" form on a worker's public page.
 */
final class PublicLeadController extends Controller
{
    public function store(StoreLeadRequest $request, User $worker, SubmitLead $submitLead): RedirectResponse
    {
        $submitLead->handle(
            $worker,
            $request->string('name')->toString(),
            $request->string('phone')->toString(),
            $request->string('message')->toString(),
        );

        return redirect()
            ->to(route('public-profile.show', $worker).'#pedir-cotizacion')
            ->with('status', 'lead-sent');
    }
}

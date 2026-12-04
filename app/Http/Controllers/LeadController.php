<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Lead;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * The requests for a quote a worker received from their public page.
 */
final class LeadController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Lead::class);

        return view('leads.index', [
            'leads' => $this->currentUser($request)->leads()->latest()->latest('id')->paginate(20),
        ]);
    }

    public function show(Lead $lead): View
    {
        Gate::authorize('view', $lead);

        return view('leads.show', ['lead' => $lead]);
    }
}

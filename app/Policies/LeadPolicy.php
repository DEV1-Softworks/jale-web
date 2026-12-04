<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Auth\Access\Response;

final class LeadPolicy
{
    /**
     * Every worker has a list; it only ever holds their own leads.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Another worker's lead does not exist, as far as this worker can tell.
     */
    public function view(User $user, Lead $lead): Response
    {
        return $lead->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}

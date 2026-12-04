<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Quote;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * A worker sees and changes their own quotes only. Another worker's quote
 * does not exist, as far as this worker can tell: 404, never 403.
 *
 * Whether the quote's state allows the change is decided by the action,
 * under a row lock.
 */
final class QuotePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function view(User $user, Quote $quote): Response
    {
        return $this->owns($user, $quote);
    }

    public function update(User $user, Quote $quote): Response
    {
        return $this->owns($user, $quote);
    }

    public function send(User $user, Quote $quote): Response
    {
        return $this->owns($user, $quote);
    }

    public function cancel(User $user, Quote $quote): Response
    {
        return $this->owns($user, $quote);
    }

    public function requestBalance(User $user, Quote $quote): Response
    {
        return $this->owns($user, $quote);
    }

    public function sendReceipt(User $user, Quote $quote): Response
    {
        return $this->owns($user, $quote);
    }

    private function owns(User $user, Quote $quote): Response
    {
        return $quote->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}

<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PeyConnection;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * A worker connects, sees and checks their own Pey account only. Another
 * worker's connection does not exist, as far as this worker can tell: 404,
 * never 403.
 */
final class PeyConnectionPolicy
{
    /**
     * Every worker may connect their own account. The controller only ever
     * writes to the signed-in worker's row.
     */
    public function connect(User $user): bool
    {
        return true;
    }

    public function view(User $user, PeyConnection $connection): Response
    {
        return $this->owns($user, $connection);
    }

    public function verify(User $user, PeyConnection $connection): Response
    {
        return $this->owns($user, $connection);
    }

    private function owns(User $user, PeyConnection $connection): Response
    {
        return $connection->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}

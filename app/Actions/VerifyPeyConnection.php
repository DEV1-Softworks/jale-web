<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\PeyConnectionStatus;
use App\Enums\PeyKeyCheckResult;
use App\Exceptions\PeyConnectionException;
use App\Models\PeyConnection;

/**
 * Tries the stored key again, so a worker can see whether Pey still accepts
 * it.
 */
final class VerifyPeyConnection
{
    public function __construct(private readonly CheckPeyKey $checkPeyKey) {}

    /**
     * @throws PeyConnectionException when Pey cannot be reached; the connection is left as it was
     */
    public function handle(PeyConnection $connection): PeyConnection
    {
        $result = $this->checkPeyKey->handle($connection->worker()->firstOrFail());

        if ($result === PeyKeyCheckResult::Unreachable) {
            throw PeyConnectionException::unreachable();
        }

        if ($result === PeyKeyCheckResult::Accepted) {
            $connection->status = PeyConnectionStatus::Connected;
            $connection->verified_at = now();
        } else {
            $connection->status = PeyConnectionStatus::Rejected;
        }

        $connection->save();

        return $connection;
    }
}

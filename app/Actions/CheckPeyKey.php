<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\PeyKeyCheckResult;
use App\Models\User;
use App\Pey\WorkerPey;
use Dev1\Pey\Exception\AuthenticationException;
use Dev1\Pey\Exception\ForbiddenException;
use Dev1\Pey\Exception\PeyException;
use Illuminate\Support\Facades\Log;

/**
 * Tries a worker's Pey key on a call that only reads: the first page of
 * `GET /transaction/api-key`. It moves no money and creates nothing.
 */
final class CheckPeyKey
{
    public function __construct(
        private readonly WorkerPey $workerPey,
    ) {}

    public function handle(User $worker): PeyKeyCheckResult
    {
        try {
            $this->workerPey->client($worker->ulid)->transactions()->listForApiKey();
        } catch (AuthenticationException|ForbiddenException) {
            return PeyKeyCheckResult::Rejected;
        } catch (PeyException $e) {
            // The SDK's messages carry no credential, but the class and the
            // status are all that is needed here.
            Log::warning('Pey could not be reached to check a key.', [
                'worker_id' => $worker->id,
                'exception' => $e::class,
                'http_status' => $e->httpStatus(),
            ]);

            return PeyKeyCheckResult::Unreachable;
        }

        return PeyKeyCheckResult::Accepted;
    }
}

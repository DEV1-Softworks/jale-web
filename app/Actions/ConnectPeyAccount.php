<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\PeyCredentialsData;
use App\Enums\PeyKeyCheckResult;
use App\Exceptions\PeyConnectionException;
use App\Models\PeyConnection;
use App\Models\User;
use App\Pey\WorkerCredentialsResolver;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Connects a worker's own Pey account, or replaces the one they had.
 */
final class ConnectPeyAccount
{
    public function __construct(
        private readonly WorkerCredentialsResolver $resolver,
        private readonly CheckPeyKey $checkPeyKey,
    ) {}

    /**
     * The key is tried against Pey first and stored only if Pey accepts it.
     * When it does not, what the worker had before stays as it was.
     *
     * @throws PeyConnectionException when Pey rejects the key or cannot be reached
     */
    public function handle(User $worker, #[SensitiveParameter] PeyCredentialsData $data): PeyConnection
    {
        $result = $this->resolver->trying(
            $worker->ulid,
            $data->tenantCredentials(),
            fn (): PeyKeyCheckResult => $this->checkPeyKey->handle($worker),
        );

        if ($result === PeyKeyCheckResult::Rejected) {
            throw PeyConnectionException::keyRejected();
        }

        if ($result === PeyKeyCheckResult::Unreachable) {
            throw PeyConnectionException::unreachableBeforeSaving();
        }

        return DB::transaction(function () use ($worker, $data): PeyConnection {
            // One connection per worker: the lock makes a double submit
            // update the same row instead of racing to insert two.
            User::query()->whereKey($worker->id)->lockForUpdate()->firstOrFail();

            $connection = $worker->peyConnection()->first() ?? $worker->peyConnection()->make();
            $connection->replaceCredentials($data);
            $connection->save();

            return $connection;
        });
    }
}

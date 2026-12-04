<?php

declare(strict_types=1);

namespace App\Pey;

use App\Models\PeyConnection;
use Closure;
use Dev1\Pey\Laravel\Tenancy\TenantCredentials;
use Dev1\Pey\Laravel\Tenancy\TenantCredentialsResolver;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * Tells the Pey packages which credentials belong to a worker. The tenant id
 * is the worker's ULID, so a client asked for that ULID (see WorkerPey) charges
 * with that worker's key, and `/webhooks/pey/{ulid}` verifies with that
 * worker's secret.
 *
 * The packages ask on every use and cache nothing, so a key a worker replaces
 * stops being used at once.
 */
final class WorkerCredentialsResolver implements TenantCredentialsResolver
{
    /**
     * Credentials being checked with Pey before they are stored.
     *
     * @var array<string, TenantCredentials>
     */
    private array $candidates = [];

    public function resolve(string $tenant): ?TenantCredentials
    {
        if (isset($this->candidates[$tenant])) {
            return $this->candidates[$tenant];
        }

        // Anything that is not a ULID cannot be a worker: no query for it.
        if (! Str::isUlid($tenant)) {
            return null;
        }

        return PeyConnection::query()
            ->whereRelation('worker', 'ulid', $tenant)
            ->first()
            ?->credentials();
    }

    /**
     * Runs $callback with $candidate as the worker's credentials, without
     * storing them. A key Pey has not accepted never reaches the database.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public function trying(string $tenant, #[SensitiveParameter] TenantCredentials $candidate, Closure $callback): mixed
    {
        $this->candidates[$tenant] = $candidate;

        try {
            return $callback();
        } finally {
            unset($this->candidates[$tenant]);
        }
    }
}

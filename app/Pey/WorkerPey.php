<?php

declare(strict_types=1);

namespace App\Pey;

use App\Enums\PeyMode;
use App\Pey\Fake\FakePeyAccounts;
use App\Pey\Fake\StoredFakeClient;
use Dev1\Pey\Exception\ConfigurationException;
use Dev1\Pey\Idempotency\IdempotencyStore;
use Dev1\Pey\Idempotency\IdempotentRequests;
use Dev1\Pey\Laravel\Facades\Pey;
use Dev1\Pey\Laravel\Tenancy\TenantCredentialsResolver;
use Dev1\Pey\PeyClientInterface;
use Illuminate\Contracts\Container\Container;
use Psr\Clock\ClockInterface;

/**
 * The one door from the app to a worker's Pey account.
 *
 * In live mode it is the Pey packages and nothing else: the client of that
 * worker's own key. In fake mode (PEY_MODE=fake) it is that worker's made-up
 * account, which lasts between requests, jobs and commands.
 */
final class WorkerPey
{
    public function __construct(
        private readonly Container $container,
    ) {}

    /**
     * A client that asks Pey with the worker's own key.
     *
     * @throws ConfigurationException when the worker has no Pey account, or their key is not valid
     */
    public function client(string $workerUlid): PeyClientInterface
    {
        if (! PeyMode::current()->isFake()) {
            return Pey::forTenant($workerUlid);
        }

        // As with the real Pey, a worker who never connected has no account.
        if ($this->container->make(TenantCredentialsResolver::class)->resolve($workerUlid) === null) {
            throw ConfigurationException::because('This worker has no Pey account.');
        }

        return new StoredFakeClient($this->container->make(FakePeyAccounts::class), $workerUlid);
    }

    /**
     * The SDK's IdempotentRequests on the worker's client: what creates a
     * charge, at most once for each key.
     *
     * @throws ConfigurationException when the worker has no Pey account, or their key is not valid
     */
    public function idempotent(string $workerUlid): IdempotentRequests
    {
        if (! PeyMode::current()->isFake()) {
            return Pey::idempotentFor($workerUlid);
        }

        return new IdempotentRequests(
            $this->client($workerUlid),
            $this->container->make(IdempotencyStore::class),
            clock: $this->container->make(ClockInterface::class),
        );
    }
}

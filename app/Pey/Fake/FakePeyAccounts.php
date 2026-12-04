<?php

declare(strict_types=1);

namespace App\Pey\Fake;

use Closure;
use Dev1\Pey\Exception\PeyException;
use Dev1\Pey\Testing\FakePeyClient;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use LogicException;
use Psr\Clock\ClockInterface;

/**
 * The made-up Pey accounts of fake mode, one for each worker, kept in the
 * cache so that a web request, a queued job and a command all see the same
 * charges.
 *
 * It is the Pey SDK's own FakePeyClient, saved and restored with its
 * snapshot() and fromSnapshot(). As the SDK asks, a lock is held from the
 * moment an account is read until it is saved again, and the snapshot is
 * never parsed or edited here. It holds no secret: a fake has no key.
 */
final class FakePeyAccounts
{
    /** Longer than anything done with an account while it is held. */
    private const LOCK_SECONDS = 30;

    private const WAIT_SECONDS = 10;

    public function __construct(
        private readonly ClockInterface $clock,
    ) {}

    /**
     * Runs $callback on the worker's account and saves what it changed.
     *
     * @template TResult
     *
     * @param  Closure(FakePeyClient): TResult  $callback
     * @return TResult
     *
     * @throws LockTimeoutException when the account stays in use by another process
     * @throws LogicException when the fake refuses what $callback asks of it, such as paying a charge twice
     * @throws PeyException what the fake answers, as Pey would
     */
    public function using(string $workerUlid, Closure $callback): mixed
    {
        $key = 'pey-fake:account:'.$workerUlid;
        $lock = Cache::lock($key.':lock', self::LOCK_SECONDS);

        $lock->block(self::WAIT_SECONDS);

        try {
            $snapshot = Cache::get($key);

            // Ids are random, as each worker's are at Pey: no two accounts
            // ever give the same one.
            $account = is_string($snapshot)
                ? FakePeyClient::fromSnapshot($snapshot, [], $this->clock)
                : new FakePeyClient([], $this->clock, uniqueIds: true);

            try {
                return $callback($account);
            } finally {
                Cache::forever($key, $account->snapshot());
            }
        } finally {
            $lock->release();
        }
    }
}

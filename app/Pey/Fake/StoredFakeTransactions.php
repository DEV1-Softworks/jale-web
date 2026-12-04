<?php

declare(strict_types=1);

namespace App\Pey\Fake;

use Dev1\Pey\Dto\Response\Transaction;
use Dev1\Pey\Dto\Response\TransactionPage;
use Dev1\Pey\Resources\TransactionsInterface;
use Dev1\Pey\Testing\FakePeyClient;
use Generator;

/**
 * The transactions of a worker's made-up Pey account. See StoredFakeClient.
 *
 * A listing is read whole while the account is held and handed out
 * afterwards, so no lock is kept while the caller goes through it.
 */
final class StoredFakeTransactions implements TransactionsInterface
{
    public function __construct(
        private readonly FakePeyAccounts $accounts,
        private readonly string $workerUlid,
    ) {}

    public function get(string $id): Transaction
    {
        return $this->accounts->using($this->workerUlid, static fn (FakePeyClient $pey): Transaction => $pey->transactions()->get($id));
    }

    public function listForApiKey(?string $nextToken = null): TransactionPage
    {
        return $this->accounts->using($this->workerUlid, static fn (FakePeyClient $pey): TransactionPage => $pey->transactions()->listForApiKey($nextToken));
    }

    public function listForBankAccount(string $bankAccountId, ?string $nextToken = null): TransactionPage
    {
        return $this->accounts->using($this->workerUlid, static fn (FakePeyClient $pey): TransactionPage => $pey->transactions()->listForBankAccount($bankAccountId, $nextToken));
    }

    public function listForCodiQr(string $codiQrId, ?string $nextToken = null): TransactionPage
    {
        return $this->accounts->using($this->workerUlid, static fn (FakePeyClient $pey): TransactionPage => $pey->transactions()->listForCodiQr($codiQrId, $nextToken));
    }

    public function allForApiKey(): Generator
    {
        yield from $this->accounts->using($this->workerUlid, static fn (FakePeyClient $pey): array => iterator_to_array($pey->transactions()->allForApiKey(), false));
    }

    public function allForBankAccount(string $bankAccountId): Generator
    {
        yield from $this->accounts->using($this->workerUlid, static fn (FakePeyClient $pey): array => iterator_to_array($pey->transactions()->allForBankAccount($bankAccountId), false));
    }

    public function allForCodiQr(string $codiQrId): Generator
    {
        yield from $this->accounts->using($this->workerUlid, static fn (FakePeyClient $pey): array => iterator_to_array($pey->transactions()->allForCodiQr($codiQrId), false));
    }
}

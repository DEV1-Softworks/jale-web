<?php

declare(strict_types=1);

namespace App\Pey\Fake;

use Dev1\Pey\PeyClientInterface;
use Dev1\Pey\Resources\BankAccountsInterface;
use Dev1\Pey\Resources\CodiInterface;
use Dev1\Pey\Resources\PaymentLinksInterface;
use Dev1\Pey\Resources\TransactionsInterface;
use LogicException;

/**
 * A worker's made-up Pey account, as the client the app's code expects.
 * Every call reads the account from the cache, runs on the SDK's fake and
 * saves it again, so nothing is kept in this object.
 */
final class StoredFakeClient implements PeyClientInterface
{
    public function __construct(
        private readonly FakePeyAccounts $accounts,
        private readonly string $workerUlid,
    ) {}

    public function codi(): CodiInterface
    {
        return new StoredFakeCodi($this->accounts, $this->workerUlid);
    }

    public function bankAccounts(): BankAccountsInterface
    {
        throw new LogicException('Jale never registers a bank account at Pey, in any mode.');
    }

    public function paymentLinks(): PaymentLinksInterface
    {
        return new StoredFakePaymentLinks($this->accounts, $this->workerUlid);
    }

    public function transactions(): TransactionsInterface
    {
        return new StoredFakeTransactions($this->accounts, $this->workerUlid);
    }
}

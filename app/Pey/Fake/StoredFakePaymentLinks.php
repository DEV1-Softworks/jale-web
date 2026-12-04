<?php

declare(strict_types=1);

namespace App\Pey\Fake;

use Dev1\Pey\Dto\Request\CreatePaymentLinkRequest;
use Dev1\Pey\Dto\Request\UpdatePaymentLinkRequest;
use Dev1\Pey\Dto\Response\CreatedPaymentLink;
use Dev1\Pey\Dto\Response\PaymentLink;
use Dev1\Pey\Dto\Response\UpdatedPaymentLink;
use Dev1\Pey\Resources\PaymentLinksInterface;
use Dev1\Pey\Testing\FakePeyClient;

/**
 * Payment links on a worker's made-up Pey account. See StoredFakeClient.
 */
final class StoredFakePaymentLinks implements PaymentLinksInterface
{
    public function __construct(
        private readonly FakePeyAccounts $accounts,
        private readonly string $workerUlid,
    ) {}

    public function create(CreatePaymentLinkRequest $request): CreatedPaymentLink
    {
        return $this->accounts->using($this->workerUlid, static fn (FakePeyClient $pey): CreatedPaymentLink => $pey->paymentLinks()->create($request));
    }

    public function update(UpdatePaymentLinkRequest $request): UpdatedPaymentLink
    {
        return $this->accounts->using($this->workerUlid, static fn (FakePeyClient $pey): UpdatedPaymentLink => $pey->paymentLinks()->update($request));
    }

    public function get(string $id): PaymentLink
    {
        return $this->accounts->using($this->workerUlid, static fn (FakePeyClient $pey): PaymentLink => $pey->paymentLinks()->get($id));
    }
}

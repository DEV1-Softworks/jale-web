<?php

declare(strict_types=1);

namespace App\Pey\Fake;

use Dev1\Pey\Dto\Request\CreatePushNotificationRequest;
use Dev1\Pey\Dto\Request\CreateQrRequest;
use Dev1\Pey\Dto\Response\PushNotification;
use Dev1\Pey\Dto\Response\QrCode;
use Dev1\Pey\Resources\CodiInterface;
use Dev1\Pey\Testing\FakePeyClient;

/**
 * CoDi charges on a worker's made-up Pey account. See StoredFakeClient.
 */
final class StoredFakeCodi implements CodiInterface
{
    public function __construct(
        private readonly FakePeyAccounts $accounts,
        private readonly string $workerUlid,
    ) {}

    public function createQr(CreateQrRequest $request): QrCode
    {
        return $this->accounts->using($this->workerUlid, static fn (FakePeyClient $pey): QrCode => $pey->codi()->createQr($request));
    }

    public function createPushNotification(CreatePushNotificationRequest $request): PushNotification
    {
        return $this->accounts->using($this->workerUlid, static fn (FakePeyClient $pey): PushNotification => $pey->codi()->createPushNotification($request));
    }
}

<?php

declare(strict_types=1);

namespace App\Data;

use Dev1\Pey\Laravel\Tenancy\TenantCredentials;
use Dev1\Pey\Security\Secret;
use SensitiveParameter;

/**
 * What a worker types to connect their Pey account, already validated.
 *
 * Every value travels inside the SDK's Secret, which prints as [REDACTED]
 * and refuses to be serialized, so none of them can reach a log, a stack
 * trace, a queued job or an event by accident.
 */
final readonly class PeyCredentialsData
{
    public function __construct(
        #[SensitiveParameter]
        public Secret $apiKey,
        #[SensitiveParameter]
        public Secret $webhookSecret,
        #[SensitiveParameter]
        public Secret $clabe,
    ) {}

    /**
     * The form the Pey packages take them in.
     */
    public function tenantCredentials(): TenantCredentials
    {
        return new TenantCredentials($this->apiKey, [$this->webhookSecret]);
    }
}

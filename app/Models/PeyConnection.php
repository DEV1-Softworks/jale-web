<?php

declare(strict_types=1);

namespace App\Models;

use App\Data\PeyCredentialsData;
use App\Enums\PeyConnectionStatus;
use Database\Factories\PeyConnectionFactory;
use Dev1\Pey\Laravel\Tenancy\TenantCredentials;
use Dev1\Pey\Security\Secret;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use SensitiveParameter;

/**
 * A worker's own Pey account: the API key their charges are created with, the
 * secret their webhooks are verified with and the CLABE that receives the
 * money.
 *
 * The three are encrypted at rest, hidden from arrays and JSON, and never
 * mass-assigned. This row is the only place they exist: everything else shows
 * `key_last4` and `clabe_last4`.
 */
#[Hidden(['api_key', 'webhook_secret', 'clabe'])]
final class PeyConnection extends Model
{
    /** @use HasFactory<PeyConnectionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'clabe' => 'encrypted',
            'status' => PeyConnectionStatus::class,
            'verified_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function worker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Replaces the stored credentials with ones Pey has just accepted.
     */
    public function replaceCredentials(#[SensitiveParameter] PeyCredentialsData $data): void
    {
        $this->api_key = $data->apiKey->reveal();
        $this->key_last4 = substr($data->apiKey->reveal(), -4);
        $this->webhook_secret = $data->webhookSecret->reveal();
        $this->clabe = $data->clabe->reveal();
        $this->clabe_last4 = substr($data->clabe->reveal(), -4);
        $this->status = PeyConnectionStatus::Connected;
        $this->verified_at = now();
    }

    /**
     * The decrypted credentials, wrapped for the Pey packages. Call it only
     * where a request to Pey is about to be made or a webhook verified.
     */
    public function credentials(): TenantCredentials
    {
        return new TenantCredentials(
            new Secret($this->api_key),
            [new Secret($this->webhook_secret)],
        );
    }

    /**
     * Pey answered that it no longer accepts the key. Nothing is asked with
     * it again until the worker connects their account once more.
     */
    public function markRejected(): void
    {
        $this->status = PeyConnectionStatus::Rejected;
        $this->save();
    }

    public function isUsable(): bool
    {
        return $this->status === PeyConnectionStatus::Connected;
    }
}

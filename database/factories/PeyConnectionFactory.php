<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PeyConnectionStatus;
use App\Models\PeyConnection;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A connected Pey account with made-up credentials.
 *
 * The key and the webhook secret are built at runtime, so no literal in the
 * repository looks like a credential.
 *
 * @extends Factory<PeyConnection>
 */
final class PeyConnectionFactory extends Factory
{
    /**
     * A CLABE with a correct check digit that belongs to nobody: the example
     * the Pey SDK documents.
     */
    public const CLABE = '012180001234567899';

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $apiKey = self::apiKey();

        return [
            'user_id' => User::factory(),
            'api_key' => $apiKey,
            'key_last4' => substr($apiKey, -4),
            'webhook_secret' => self::webhookSecret(),
            'clabe' => self::CLABE,
            'clabe_last4' => substr(self::CLABE, -4),
            'status' => PeyConnectionStatus::Connected,
            'verified_at' => now(),
        ];
    }

    /**
     * Pey answered that the stored key is no longer valid.
     */
    public function rejected(): static
    {
        return $this->state(['status' => PeyConnectionStatus::Rejected]);
    }

    /**
     * A made-up API key that ends in $ending.
     */
    public static function apiKey(string $ending = 'Zq41'): string
    {
        return 'jale-fake-key-'.str_repeat('0', 14).$ending;
    }

    /**
     * A made-up webhook secret in Pey's format: `whsec_` and base64.
     */
    public static function webhookSecret(string $seed = 'jale'): string
    {
        return 'whsec_'.base64_encode(str_pad($seed, 24, '-'));
    }
}

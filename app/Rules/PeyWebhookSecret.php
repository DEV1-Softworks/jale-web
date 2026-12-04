<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\Text;
use Closure;
use Dev1\Pey\Exception\ConfigurationException;
use Dev1\Pey\Webhooks\WebhookVerifier;
use Illuminate\Contracts\Validation\ValidationRule;
use SensitiveParameter;

/**
 * A webhook secret in the form Pey gives it (`whsec_…`).
 *
 * The SDK's own verifier decides: it is the code that will use the secret
 * when a webhook arrives, so what it accepts here it accepts then.
 */
final readonly class PeyWebhookSecret implements ValidationRule
{
    public function validate(string $attribute, #[SensitiveParameter] mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isAccepted($value)) {
            $fail(Text::translate('Copy the webhook secret that Pey gives you. It starts with whsec_.'));
        }
    }

    private static function isAccepted(#[SensitiveParameter] string $secret): bool
    {
        try {
            new WebhookVerifier($secret);
        } catch (ConfigurationException) {
            return false;
        }

        return true;
    }
}

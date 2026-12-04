<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PaymentFailure;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\Quote;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * The deposit of a quote, $750.00, asked by notification a moment ago: Pey
 * answered and the client has six minutes to pay.
 *
 * @extends Factory<Payment>
 */
final class PaymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'quote_id' => Quote::factory()->accepted(),
            'kind' => PaymentKind::Deposit,
            'attempt' => 1,
            'method' => PaymentMethod::Push,
            'amount_centavos' => 750_00,
            'status' => PaymentStatus::Pending,
            'pey_transaction_id' => (string) Str::ulid(),
            'pey_codi_id' => (string) Str::ulid(),
            'send_started_at' => now(),
            'sent_at' => now(),
            'expires_at' => now()->addSeconds(Payment::EXPIRATION_SECONDS),
        ];
    }

    public function balance(): static
    {
        return $this->state(['kind' => PaymentKind::Balance]);
    }

    public function qr(): static
    {
        return $this->state(fn (): array => [
            'method' => PaymentMethod::Qr,
            'pey_transaction_id' => null,
            'pey_codi_id' => null,
            'pey_qr_id' => 'qr-'.Str::lower((string) Str::ulid()),
            'qr_string' => '{"TYP":20,"v":{"DEV":"00000161803561234567/0"},"ic":{"IDC":"a1b2c3d4e5"}}',
        ]);
    }

    public function link(): static
    {
        return $this->state(function (): array {
            $id = (string) Str::ulid();

            return [
                'method' => PaymentMethod::Link,
                'pey_transaction_id' => null,
                'pey_codi_id' => null,
                'pey_payment_link_id' => $id,
                'link_url' => 'https://pagos.example.com/'.$id,
                'expires_at' => now()->addSeconds(Payment::LINK_WINDOW_SECONDS),
            ];
        });
    }

    /**
     * The request to Pey is on its way: no answer yet.
     */
    public function sending(): static
    {
        return $this->state(['pey_transaction_id' => null, 'pey_codi_id' => null, 'sent_at' => null]);
    }

    /**
     * The request left and no answer came back: the charge may exist.
     */
    public function outcomeUnknown(): static
    {
        return $this->sending()->state(['outcome_unknown' => true]);
    }

    /**
     * Its time to pay passed a minute ago.
     */
    public function lapsed(): static
    {
        return $this->state(fn (): array => [
            'send_started_at' => now()->subSeconds(Payment::EXPIRATION_SECONDS + 60),
            'sent_at' => now()->subSeconds(Payment::EXPIRATION_SECONDS + 60),
            'expires_at' => now()->subMinute(),
        ]);
    }

    /**
     * Its time passed and Pey confirmed that nobody paid it.
     */
    public function expired(): static
    {
        return $this->lapsed()->state(['status' => PaymentStatus::Expired]);
    }

    public function failed(PaymentFailure $failure = PaymentFailure::Refused): static
    {
        return $this->sending()->state(['status' => PaymentStatus::Failed, 'failure' => $failure]);
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PaymentStatus::Paid,
            'paid_centavos' => $attributes['amount_centavos'],
            'paid_at' => now(),
        ]);
    }

    /**
     * Pey reports a payment of $700.00 on this charge.
     */
    public function amountMismatch(): static
    {
        return $this->state(['status' => PaymentStatus::AmountMismatch, 'paid_centavos' => 700_00]);
    }
}

<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\QuoteItemKind;
use App\Enums\QuoteStatus;
use App\Models\Quote;
use App\Models\User;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A draft of $1,500.00 with two items: $1,000.00 of labor and two materials
 * of $250.00. Half is the deposit.
 *
 * @extends Factory<Quote>
 */
final class QuoteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => 'Reparación de fuga en baño',
            'client_name' => fake()->firstName().' '.fake()->lastName(),
            'client_phone' => fake()->numerify('33########'),
            'notes' => null,
            'valid_until' => LocalTime::daysFromToday(Quote::DEFAULT_VALIDITY_DAYS),
            'deposit_percent' => 50,
            'total_centavos' => 1_500_00,
            'deposit_centavos' => 750_00,
            'balance_centavos' => 750_00,
            'status' => QuoteStatus::Draft,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Quote $quote): void {
            $quote->items()->createMany([
                ['position' => 0, 'description' => 'Mano de obra', 'kind' => QuoteItemKind::Labor, 'quantity' => 1, 'unit_price_centavos' => 1_000_00],
                ['position' => 1, 'description' => 'Tubo de cobre', 'kind' => QuoteItemKind::Material, 'quantity' => 2, 'unit_price_centavos' => 250_00],
            ]);
        });
    }

    public function sent(): static
    {
        return $this->state(fn (): array => ['status' => QuoteStatus::Sent, 'sent_at' => now()]);
    }

    public function accepted(): static
    {
        return $this->state(fn (): array => ['status' => QuoteStatus::Accepted, 'sent_at' => now(), ...self::acceptance()]);
    }

    public function depositPaid(): static
    {
        return $this->state(fn (): array => ['status' => QuoteStatus::DepositPaid, 'sent_at' => now(), ...self::acceptance()]);
    }

    /**
     * The deposit is paid and the worker asked for the rest.
     */
    public function balanceRequested(): static
    {
        return $this->state(fn (): array => ['status' => QuoteStatus::BalanceRequested, 'sent_at' => now(), ...self::acceptance()]);
    }

    /**
     * What the client typed on the public page.
     *
     * @return array<string, mixed>
     */
    private static function acceptance(): array
    {
        return [
            'viewed_at' => now(),
            'accepted_at' => now(),
            'accepted_name' => 'María López',
            'accepted_phone' => '3398765432',
            'privacy_accepted_at' => now(),
        ];
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => ['status' => QuoteStatus::Cancelled, 'cancelled_at' => now()]);
    }

    /**
     * The validity date was yesterday in central Mexico.
     */
    public function pastValidity(): static
    {
        return $this->state(fn (): array => ['valid_until' => LocalTime::daysFromToday(-1)]);
    }
}

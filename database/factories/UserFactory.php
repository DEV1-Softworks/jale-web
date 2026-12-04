<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Trade;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * A worker who verified their email and finished onboarding.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'phone' => fake()->numerify('55########'),
            'trade' => fake()->randomElement(Trade::cases()),
            'zone' => fake()->city(),
            // Short on purpose: the column holds 40 characters, and PostgreSQL
            // refuses a longer value where SQLite would keep it.
            'slug' => fake()->unique()->numerify('trabajador-######'),
            'bio' => fake()->sentence(),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * A worker who registered and has not filled in their profile yet.
     */
    public function notOnboarded(): static
    {
        return $this->state(fn (array $attributes) => [
            'phone' => null,
            'trade' => null,
            'zone' => null,
            'slug' => null,
            'bio' => null,
        ]);
    }
}

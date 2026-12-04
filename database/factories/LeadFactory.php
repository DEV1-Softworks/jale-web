<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lead>
 */
final class LeadFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->firstName().' '.fake()->lastName(),
            'phone' => fake()->numerify('33########'),
            'message' => fake()->sentence(12),
            'privacy_accepted_at' => now(),
        ];
    }
}

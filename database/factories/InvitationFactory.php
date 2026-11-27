<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Client;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invitation>
 */
class InvitationFactory extends Factory
{
    /**
     * Define the model's default state. Use withToken() when a test needs the plain token.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'email' => fake()->unique()->safeEmail(),
            'role' => Role::Member,
            'token_hash' => Invitation::hashToken(bin2hex(random_bytes(32))),
            'invited_by' => User::factory(),
            'expires_at' => now()->addDays(Invitation::EXPIRES_AFTER_DAYS),
        ];
    }

    public function withToken(string $token): static
    {
        return $this->state(fn (array $attributes) => ['token_hash' => Invitation::hashToken($token)]);
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => ['role' => Role::Admin]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => ['expires_at' => now()->subMinute()]);
    }

    public function accepted(): static
    {
        return $this->state(fn (array $attributes) => ['accepted_at' => now()->subHour()]);
    }

    public function revoked(): static
    {
        return $this->state(fn (array $attributes) => ['revoked_at' => now()->subHour()]);
    }
}

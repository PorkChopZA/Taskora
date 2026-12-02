<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Board;
use App\Models\Client;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Membership>
 */
class MembershipFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'user_id' => User::factory(),
            'role' => Role::Member,
        ];
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => ['role' => Role::Admin]);
    }

    /**
     * Give the member access to these boards of their client (ADR-30).
     */
    public function onBoards(Board ...$boards): static
    {
        return $this->afterCreating(function (Membership $membership) use ($boards): void {
            foreach ($boards as $board) {
                $board->addMember($membership->user);
            }
        });
    }
}

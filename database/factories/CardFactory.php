<?php

namespace Database\Factories;

use App\Models\Card;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Card>
 */
class CardFactory extends Factory
{
    /**
     * Define the model's default state. board_id and client_id follow the swimlane.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'swimlane_id' => Swimlane::factory(),
            'board_id' => fn (array $attributes) => Swimlane::query()->withoutGlobalScopes()->findOrFail($attributes['swimlane_id'])->board_id,
            'client_id' => fn (array $attributes) => Swimlane::query()->withoutGlobalScopes()->findOrFail($attributes['swimlane_id'])->client_id,
            'title' => ucfirst(fake()->words(3, true)),
            'description' => fake()->optional()->sentence(),
            'position' => fake()->unique()->numberBetween(1, 100000) * Card::POSITION_GAP,
            'created_by' => User::factory(),
        ];
    }

    public function archived(): static
    {
        return $this->state(fn (array $attributes) => ['archived_at' => now()->subDay()]);
    }
}

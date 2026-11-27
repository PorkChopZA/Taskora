<?php

namespace Database\Factories;

use App\Models\Board;
use App\Models\Swimlane;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Swimlane>
 */
class SwimlaneFactory extends Factory
{
    /**
     * Define the model's default state. client_id follows the board.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'board_id' => Board::factory(),
            'client_id' => fn (array $attributes) => Board::query()->withoutGlobalScopes()->findOrFail($attributes['board_id'])->client_id,
            'name' => ucfirst(fake()->word()),
            'position' => fake()->unique()->numberBetween(1, 1000) * Swimlane::POSITION_GAP,
        ];
    }

    public function archived(): static
    {
        return $this->state(fn (array $attributes) => ['archived_at' => now()->subDay()]);
    }
}

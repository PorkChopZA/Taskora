<?php

namespace Database\Factories;

use App\Enums\LabelColour;
use App\Models\Board;
use App\Models\Label;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Label>
 */
class LabelFactory extends Factory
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
            'name' => ucfirst(fake()->unique()->word()),
            'colour' => fake()->randomElement(LabelColour::cases()),
        ];
    }
}

<?php

namespace Database\Factories;

use App\Models\Card;
use App\Models\ChecklistItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChecklistItem>
 */
class ChecklistItemFactory extends Factory
{
    /**
     * Define the model's default state. client_id follows the card.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'card_id' => Card::factory(),
            'client_id' => fn (array $attributes) => Card::query()->withoutGlobalScopes()->findOrFail($attributes['card_id'])->client_id,
            'body' => ucfirst(fake()->words(4, true)),
            'position' => fake()->unique()->numberBetween(1, 100000) * ChecklistItem::POSITION_GAP,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes) => ['completed_at' => now()]);
    }
}

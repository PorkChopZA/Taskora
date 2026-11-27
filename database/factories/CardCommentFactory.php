<?php

namespace Database\Factories;

use App\Models\Card;
use App\Models\CardComment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CardComment>
 */
class CardCommentFactory extends Factory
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
            'user_id' => User::factory(),
            'body' => fake()->sentence(),
        ];
    }
}

<?php

namespace Database\Factories;

use App\Models\Attachment;
use App\Models\Card;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Attachment>
 */
class AttachmentFactory extends Factory
{
    /**
     * Define the model's default state. client_id follows the card; the file itself is not written.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'card_id' => Card::factory(),
            'client_id' => fn (array $attributes) => Card::query()->withoutGlobalScopes()->findOrFail($attributes['card_id'])->client_id,
            'uploaded_by' => User::factory(),
            'original_name' => fake()->word().'.pdf',
            'path' => fn (array $attributes) => Attachment::pathFor(
                Card::query()->withoutGlobalScopes()->findOrFail($attributes['card_id']),
                (string) Str::uuid7(),
                'pdf',
            ),
            'mime_type' => 'application/pdf',
            'size_bytes' => fake()->numberBetween(1_000, 2_000_000),
        ];
    }
}

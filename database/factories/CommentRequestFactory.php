<?php

namespace Database\Factories;

use App\Models\Card;
use App\Models\CommentRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CommentRequest>
 */
class CommentRequestFactory extends Factory
{
    /**
     * Define the model's default state: a waiting request that shows the title only. client_id follows the card. The
     * token is random and unknown; use withToken() to open the link in a test.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'card_id' => Card::factory(),
            'client_id' => fn (array $attributes) => Card::query()->withoutGlobalScopes()->findOrFail($attributes['card_id'])->client_id,
            'requested_by' => User::factory(),
            'recipient_email' => fake()->unique()->safeEmail(),
            'reason' => fake()->sentence(),
            'show_title' => true,
            'show_description' => false,
            'show_comments' => false,
            'token_hash' => CommentRequest::hashToken(CommentRequest::newToken()),
            'expires_at' => now()->addDays(CommentRequest::EXPIRES_AFTER_DAYS),
        ];
    }

    public function withToken(string $token): static
    {
        return $this->state(['token_hash' => CommentRequest::hashToken($token)]);
    }

    public function showingEverything(): static
    {
        return $this->state(['show_title' => true, 'show_description' => true, 'show_comments' => true]);
    }

    public function expired(): static
    {
        return $this->state(['expires_at' => now()->subMinute()]);
    }

    public function revoked(): static
    {
        return $this->state(['revoked_at' => now()]);
    }
}

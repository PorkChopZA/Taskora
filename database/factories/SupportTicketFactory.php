<?php

namespace Database\Factories;

use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Client;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A ticket row only, without a timeline. Tests that need comments open tickets through
 * App\Support\SupportTickets.
 *
 * @extends Factory<SupportTicket>
 */
class SupportTicketFactory extends Factory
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
            'opened_by' => User::factory(),
            'subject' => ucfirst(fake()->words(4, true)),
            'category' => TicketCategory::Other,
            'status' => TicketStatus::New,
            'priority' => TicketPriority::Normal,
            'last_activity_at' => now(),
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => TicketStatus::Completed,
            'viewed_at' => now(),
            'completed_at' => now(),
        ]);
    }
}

<?php

namespace Database\Factories;

use App\Enums\BillingPeriod;
use App\Enums\SubscriptionStatus;
use App\Models\Client;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Client>
 */
class ClientFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(100, 999),
        ];
    }

    /**
     * Put the client on a paid plan set by hand (ADR-33), so tests of other features aren't held back by Free's
     * limits. Team pays for $members members.
     */
    public function onPlan(string $code, int $members = 100): static
    {
        return $this->afterCreating(function (Client $client) use ($code, $members): void {
            $plan = Plan::query()->where('code', $code)->firstOrFail();

            (new Subscription)->forceFill([
                'client_id' => $client->id,
                'plan_id' => $plan->id,
                'billing_period' => BillingPeriod::Monthly,
                'members' => $plan->chargesPerMember() ? $members : 1,
                'amount_cents' => 0,
                'status' => SubscriptionStatus::Active,
                'provider' => Subscription::PROVIDER_MANUAL,
            ])->save();
        });
    }

    /**
     * Indicate that the client is suspended.
     */
    public function suspended(): static
    {
        return $this->state(fn (array $attributes) => [
            'suspended_at' => now(),
        ]);
    }
}

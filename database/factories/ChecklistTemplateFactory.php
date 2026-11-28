<?php

namespace Database\Factories;

use App\Models\ChecklistTemplate;
use App\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChecklistTemplate>
 */
class ChecklistTemplateFactory extends Factory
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
            'name' => ucfirst(fake()->unique()->words(2, true)),
        ];
    }

    /**
     * Give the template these items, in order.
     *
     * @param  list<string>  $bodies
     */
    public function withItems(array $bodies): static
    {
        return $this->afterCreating(fn (ChecklistTemplate $template) => $template->replaceItems($bodies));
    }
}

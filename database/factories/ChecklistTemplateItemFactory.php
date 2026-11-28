<?php

namespace Database\Factories;

use App\Models\ChecklistItem;
use App\Models\ChecklistTemplate;
use App\Models\ChecklistTemplateItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChecklistTemplateItem>
 */
class ChecklistTemplateItemFactory extends Factory
{
    /**
     * Define the model's default state. client_id follows the template.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'checklist_template_id' => ChecklistTemplate::factory(),
            'client_id' => fn (array $attributes) => ChecklistTemplate::query()->withoutGlobalScopes()->findOrFail($attributes['checklist_template_id'])->client_id,
            'body' => ucfirst(fake()->words(4, true)),
            'position' => fake()->unique()->numberBetween(1, 100000) * ChecklistItem::POSITION_GAP,
        ];
    }
}

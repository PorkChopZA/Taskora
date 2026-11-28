<?php

namespace App\Http\Requests\Client;

use App\Models\ChecklistItem;
use App\Models\ChecklistTemplate;
use App\Models\Client;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Create or change a checklist template (ADR-19): a name, unique in the client regardless of capitals, and
 * its items, one per line. Blank lines are ignored. Access is checked by the route's
 * manage-checklist-templates gate.
 */
class ChecklistTemplateRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $lines = preg_split('/\R/', $this->string('items')->toString()) ?: [];

        $this->merge([
            'name' => $this->string('name')->squish()->toString(),
            'item_lines' => array_values(array_filter(
                array_map(fn (string $line): string => preg_replace('/\s+/u', ' ', trim($line)) ?? '', $lines),
                fn (string $line): bool => $line !== '',
            )),
        ]);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.ChecklistTemplate::NAME_MAX_LENGTH],
            'item_lines' => ['array', 'min:1', 'max:'.ChecklistTemplate::MAX_ITEMS],
            'item_lines.*' => ['string', 'max:'.ChecklistItem::MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'item_lines.min' => 'Add at least one item, one per line.',
            'item_lines.max' => 'A template can have at most '.ChecklistTemplate::MAX_ITEMS.' items.',
            'item_lines.*.max' => 'Each item can be at most '.ChecklistItem::MAX_LENGTH.' characters. Line :position is longer.',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var Client $client */
                $client = $this->route('client');
                $template = $this->route('checklistTemplate');

                $taken = $client->checklistTemplates()
                    ->whereRaw('lower(name) = ?', [mb_strtolower($this->string('name')->toString())])
                    ->when($template instanceof ChecklistTemplate, fn ($query) => $query->whereKeyNot($template->getKey()))
                    ->exists();

                if ($taken) {
                    $validator->errors()->add('name', 'There is already a template with this name.');
                }
            },
        ];
    }

    /**
     * The template's items, cleaned, in order.
     *
     * @return list<string>
     */
    public function itemLines(): array
    {
        return $this->validated('item_lines');
    }
}

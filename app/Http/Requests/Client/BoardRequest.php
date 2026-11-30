<?php

namespace App\Http\Requests\Client;

use App\Enums\BoardIcon;
use App\Enums\LabelColour;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create a board, or change its name, description, icon and colour (plan Phase 3). The icon and colour are
 * optional: the create form leaves them out, and an empty colour means the brand colour.
 * Access is checked by BoardPolicy in the controller.
 */
class BoardRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $description = $this->string('description')->trim()->toString();

        $this->merge([
            'name' => $this->string('name')->squish()->toString(),
            'description' => $description === '' ? null : $description,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'icon' => ['sometimes', 'required', Rule::enum(BoardIcon::class)],
            'colour' => ['sometimes', 'nullable', Rule::enum(LabelColour::class)],
        ];
    }
}

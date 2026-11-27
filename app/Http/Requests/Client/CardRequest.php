<?php

namespace App\Http\Requests\Client;

use App\Casts\SanitizedHtml;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Add a card (title only) or edit one (title, description, due date). Access is checked by
 * BoardPolicy::updateContents in the controller.
 */
class CardRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $values = ['title' => $this->string('title')->squish()->toString()];

        foreach (['description', 'due_on'] as $field) {
            if ($this->has($field)) {
                $value = $this->string($field)->trim()->toString();
                $values[$field] = $value === '' ? null : $value;
            }
        }

        $this->merge($values);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:'.SanitizedHtml::MAX_LENGTH],
            'due_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'due_on.date_format' => 'Enter the due date as a date, for example 2026-12-31.',
        ];
    }
}

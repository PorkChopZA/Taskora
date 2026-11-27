<?php

namespace App\Http\Requests\Client;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Create or rename a board (plan Phase 3). Access is checked by BoardPolicy in the controller.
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
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }
}

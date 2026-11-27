<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The signed-in user's name and time zone (ADR-9, ADR-10).
 */
class AccountRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['name' => $this->string('name')->squish()->toString()]);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'timezone' => ['required', 'string', 'timezone:all'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['timezone.timezone' => 'Choose a time zone from the list.'];
    }
}

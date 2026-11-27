<?php

namespace App\Http\Requests\Client;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Add or rename a swimlane. Access is checked by BoardPolicy::updateContents in the controller.
 */
class SwimlaneRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:80'],
        ];
    }
}

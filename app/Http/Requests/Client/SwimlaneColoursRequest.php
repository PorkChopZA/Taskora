<?php

namespace App\Http\Requests\Client;

use App\Enums\LabelColour;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Set the header colour of a board's swimlanes from Board settings: colours[<swimlane id>] is one of the label
 * colours, or empty for the plain header. Access is checked by BoardPolicy::manageStructure in the controller.
 */
class SwimlaneColoursRequest extends FormRequest
{
    /**
     * @var string
     */
    protected $errorBag = 'swimlaneColours';

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'colours' => ['required', 'array'],
            'colours.*' => ['nullable', Rule::enum(LabelColour::class)],
        ];
    }
}

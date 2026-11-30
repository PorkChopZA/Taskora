<?php

namespace App\Http\Requests\Client;

use App\Enums\BoardIcon;
use App\Enums\LabelColour;
use App\Models\Board;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create a board, or change its name, description, icon, colour and Done swimlane (plan Phase 3, ADR-29). Those
 * last three are optional: the create form leaves them out. An empty colour means the brand colour, and an empty
 * Done swimlane means none; a Done swimlane must be one of this board's own swimlanes.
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
        /** @var Board|null $board */
        $board = $this->route('board');

        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'icon' => ['sometimes', 'required', Rule::enum(BoardIcon::class)],
            'colour' => ['sometimes', 'nullable', Rule::enum(LabelColour::class)],
            'done_swimlane_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('swimlanes', 'id')->where('board_id', $board?->getKey())],
        ];
    }
}

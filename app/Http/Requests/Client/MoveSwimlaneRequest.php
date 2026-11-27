<?php

namespace App\Http\Requests\Client;

use App\Models\Board;
use App\Models\Swimlane;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Move a swimlane between two others on the same board (ADR-7). Send the IDs of the swimlanes it should
 * land between; leave previous out to move it to the start, or next out to move it to the end.
 */
class MoveSwimlaneRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'previous_swimlane_id' => ['nullable', 'uuid'],
            'next_swimlane_id' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $previous = $this->neighbour('previous_swimlane_id');
                $next = $this->neighbour('next_swimlane_id');

                if ($previous === false || $next === false) {
                    $validator->errors()->add('swimlane', 'Swimlanes can only be moved next to other active swimlanes on this board.');
                } elseif ($previous !== null && $next !== null && $previous->position >= $next->position) {
                    $validator->errors()->add('swimlane', 'Those swimlanes are not next to each other. Reload the board and try again.');
                }
            },
        ];
    }

    /**
     * The neighbour named by the field: null when not given, false when it is not a usable neighbour.
     */
    public function neighbour(string $field): Swimlane|false|null
    {
        $id = $this->input($field);

        if ($id === null) {
            return null;
        }

        /** @var Board $board */
        $board = $this->route('board');
        /** @var Swimlane $moving */
        $moving = $this->route('swimlane');

        return $id === $moving->getKey()
            ? false
            : ($board->swimlanes()->active()->whereKey($id)->first() ?? false);
    }
}

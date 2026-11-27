<?php

namespace App\Http\Requests\Client;

use App\Models\Board;
use App\Models\Card;
use App\Models\Swimlane;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Move a card (ADR-7, plan Phases 4 and 5). Name the target swimlane, then either a position ("top" or
 * "bottom", used by the Move to menu) or the IDs of the cards it lands between (used by drag and drop).
 * The swimlane must be active and on the same board.
 */
class MoveCardRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'swimlane_id' => ['required', 'uuid'],
            'position' => ['nullable', Rule::in(['top', 'bottom'])],
            'previous_card_id' => ['nullable', 'uuid'],
            'next_card_id' => ['nullable', 'uuid'],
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

                if ($this->targetSwimlane() === null) {
                    $validator->errors()->add('swimlane_id', 'Cards can only move to an active swimlane on the same board.');

                    return;
                }

                $previous = $this->neighbour('previous_card_id');
                $next = $this->neighbour('next_card_id');

                if ($previous === false || $next === false) {
                    $validator->errors()->add('card', 'Cards can only be placed next to other active cards in the target swimlane.');
                } elseif ($previous !== null && $next !== null && $previous->position >= $next->position) {
                    $validator->errors()->add('card', 'Those cards are not next to each other. Reload the board and try again.');
                }
            },
        ];
    }

    public function targetSwimlane(): ?Swimlane
    {
        /** @var Board $board */
        $board = $this->route('board');

        return $board->swimlanes()->active()->whereKey($this->input('swimlane_id'))->first();
    }

    /**
     * The neighbour named by the field: null when not given, false when it is not a usable neighbour.
     */
    public function neighbour(string $field): Card|false|null
    {
        $id = $this->input($field);

        if ($id === null) {
            return null;
        }

        /** @var Card $moving */
        $moving = $this->route('card');

        return $id === $moving->getKey()
            ? false
            : (Card::query()->active()->where('swimlane_id', $this->input('swimlane_id'))->whereKey($id)->first() ?? false);
    }
}

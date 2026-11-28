<?php

namespace App\Http\Controllers\Client;

use App\Enums\LabelColour;
use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\Client;
use App\Models\Label;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A board's labels (ADR-13): add, rename, recolour and delete. Board administrators only (ADR-17).
 * Deleting a label takes it off every card.
 */
class LabelController extends Controller
{
    public function store(Request $request, Client $client, Board $board): RedirectResponse
    {
        Gate::authorize('manageStructure', $board);

        $label = (new Label($this->validated($request, $board)))->forceFill([
            'client_id' => $board->client_id,
            'board_id' => $board->getKey(),
        ]);
        $label->save();

        return $this->back($board, "Added the label {$label->name}.");
    }

    public function update(Request $request, Client $client, Board $board, Label $label): RedirectResponse
    {
        Gate::authorize('manageStructure', $board);

        $label->update($this->validated($request, $board, $label));

        return $this->back($board, "Saved the label {$label->name}.");
    }

    public function destroy(Client $client, Board $board, Label $label): RedirectResponse
    {
        Gate::authorize('manageStructure', $board);

        $label->delete();

        return $this->back($board, "Deleted the label {$label->name}.");
    }

    /**
     * Name (up to 40 characters, unique on the board regardless of capitals) and colour.
     *
     * @return array{name: string, colour: string}
     */
    private function validated(Request $request, Board $board, ?Label $label = null): array
    {
        $request->merge(['name' => $request->string('name')->squish()->toString()]);

        $validator = validator($request->all(), [
            'name' => ['required', 'string', 'max:40'],
            'colour' => ['required', Rule::enum(LabelColour::class)],
        ])->after(function (Validator $validator) use ($request, $board, $label): void {
            $taken = $board->labels()
                ->whereRaw('lower(name) = ?', [mb_strtolower($request->string('name')->toString())])
                ->when($label, fn ($query) => $query->whereKeyNot($label->getKey()))
                ->exists();

            if ($taken) {
                $validator->errors()->add('name', 'This board already has a label with that name.');
            }
        });

        return $validator->validateWithBag('label');
    }

    private function back(Board $board, string $status): RedirectResponse
    {
        return redirect()->to(route('client.boards.edit', ['board' => $board]).'#labels')->with('status', $status);
    }
}

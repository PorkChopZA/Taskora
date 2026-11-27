<?php

namespace App\Http\Controllers\Client;

use App\Enums\ActivityType;
use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Choose a card's labels from its board's labels (ADR-13). Each label added or removed is recorded (ADR-12).
 */
class CardLabelController extends Controller
{
    public function update(Request $request, Client $client, Board $board, Card $card): RedirectResponse
    {
        Gate::authorize('updateContents', $board);
        abort_if($card->isArchived(), 404);

        $ids = $request->validate(['label_ids' => ['nullable', 'array'], 'label_ids.*' => ['uuid']])['label_ids'] ?? [];
        $labels = $board->labels()->whereKey($ids)->get();

        if ($labels->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['label_ids' => 'Cards can only use labels from their own board.']);
        }

        DB::transaction(function () use ($request, $card, $labels): void {
            $before = $card->labels()->get();
            $card->labels()->sync($labels->mapWithKeys(fn ($label): array => [$label->getKey() => ['client_id' => $card->client_id]])->all());

            foreach ($labels->diff($before) as $label) {
                $card->recordActivity(ActivityType::LabelAdded, $request->user(), ['name' => $label->name]);
            }

            foreach ($before->diff($labels) as $label) {
                $card->recordActivity(ActivityType::LabelRemoved, $request->user(), ['name' => $label->name]);
            }
        });

        return redirect()
            ->route('client.boards.cards.show', ['board' => $board, 'card' => $card])
            ->with('status', 'Saved the labels.');
    }
}

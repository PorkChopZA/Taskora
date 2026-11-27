<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\Client\CardRequest;
use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\Swimlane;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Add, open and edit cards (plan Phase 4). An open card shows as a panel over its board, at its own URL.
 */
class CardController extends Controller
{
    public function store(CardRequest $request, Client $client, Board $board, Swimlane $swimlane): RedirectResponse
    {
        Gate::authorize('updateContents', $board);
        abort_if($swimlane->isArchived(), 404);

        $card = DB::transaction(function () use ($request, $board, $swimlane): Card {
            $card = new Card($request->safe()->only(['title']));
            $card->forceFill([
                'client_id' => $board->client_id,
                'board_id' => $board->getKey(),
                'swimlane_id' => $swimlane->getKey(),
                'created_by' => $request->user()->getKey(),
            ]);
            $card->placeAtEnd();
            $card->save();

            return $card;
        });

        return redirect()
            ->route('client.boards.show', ['board' => $board])
            ->with('status', "Added {$card->title} to {$swimlane->name}.");
    }

    public function show(Client $client, Board $board, Card $card): View
    {
        Gate::authorize('view', $board);

        return view('client.boards.show', BoardController::boardViewData($client, $board) + ['openCard' => $card->load('swimlane', 'creator', 'assignees')]);
    }

    public function update(CardRequest $request, Client $client, Board $board, Card $card): RedirectResponse
    {
        Gate::authorize('updateContents', $board);
        abort_if($card->isArchived(), 404);

        $card->update($request->validated());

        return redirect()
            ->route('client.boards.cards.show', ['board' => $board, 'card' => $card])
            ->with('status', "Saved {$card->title}.");
    }
}

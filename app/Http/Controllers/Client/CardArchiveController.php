<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Archive and restore a card (ADR-7). A restored card goes to the bottom of its swimlane.
 */
class CardArchiveController extends Controller
{
    public function store(Client $client, Board $board, Card $card): RedirectResponse
    {
        Gate::authorize('updateContents', $board);

        if (! $card->isArchived()) {
            $card->forceFill(['archived_at' => now()])->save();
        }

        return redirect()
            ->route('client.boards.show', ['board' => $board])
            ->with('status', "Archived {$card->title}. Restore it from Archived cards below the board.");
    }

    public function destroy(Client $client, Board $board, Card $card): RedirectResponse
    {
        Gate::authorize('updateContents', $board);

        if ($card->isArchived()) {
            DB::transaction(function () use ($card): void {
                $card->archived_at = null;
                $card->placeAtEnd();
                $card->save();
            });
        }

        return redirect()
            ->route('client.boards.cards.show', ['board' => $board, 'card' => $card])
            ->with('status', "Restored {$card->title}.");
    }
}

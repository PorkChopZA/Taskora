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

/**
 * Archive and restore a card (ADR-7). Board administrators only (ADR-17). A restored card goes to the
 * bottom of its swimlane.
 */
class CardArchiveController extends Controller
{
    public function store(Request $request, Client $client, Board $board, Card $card): RedirectResponse
    {
        Gate::authorize('manageStructure', $board);

        if (! $card->isArchived()) {
            DB::transaction(function () use ($request, $card): void {
                $card->forceFill(['archived_at' => now()])->save();
                $card->recordActivity(ActivityType::Archived, $request->user());
            });
        }

        return redirect()
            ->to($this->safeReturnTo($request, withoutCard: true) ?? route('client.boards.show', ['board' => $board]))
            ->with('status', "Archived {$card->title}. Find it under Archived cards at the top of the board.");
    }

    public function destroy(Request $request, Client $client, Board $board, Card $card): RedirectResponse
    {
        Gate::authorize('manageStructure', $board);

        if ($card->isArchived()) {
            DB::transaction(function () use ($request, $card): void {
                $card->archived_at = null;
                $card->placeAtEnd();
                $card->save();
                $card->recordActivity(ActivityType::Restored, $request->user());
            });
        }

        return $this->backToCard($request, $board, $card)
            ->with('status', "Restored {$card->title}.");
    }
}

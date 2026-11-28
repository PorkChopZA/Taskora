<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\Client\SwimlaneRequest;
use App\Models\Board;
use App\Models\Client;
use App\Models\Swimlane;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Add and rename swimlanes (plan Phase 4). Board administrators only (ADR-17). New swimlanes go to the
 * right-hand end of the board.
 */
class SwimlaneController extends Controller
{
    public function store(SwimlaneRequest $request, Client $client, Board $board): RedirectResponse
    {
        Gate::authorize('manageStructure', $board);

        $swimlane = DB::transaction(function () use ($request, $board): Swimlane {
            $swimlane = new Swimlane($request->validated());
            $swimlane->forceFill(['client_id' => $board->client_id, 'board_id' => $board->getKey()]);
            $swimlane->placeAtEnd();
            $swimlane->save();

            return $swimlane;
        });

        return redirect()
            ->route('client.boards.show', ['board' => $board])
            ->with('status', "Added {$swimlane->name}.");
    }

    public function update(SwimlaneRequest $request, Client $client, Board $board, Swimlane $swimlane): RedirectResponse
    {
        Gate::authorize('manageStructure', $board);
        abort_if($swimlane->isArchived(), 404);

        $swimlane->update($request->validated());

        return redirect()
            ->route('client.boards.show', ['board' => $board])
            ->with('status', "Renamed the swimlane to {$swimlane->name}.");
    }
}

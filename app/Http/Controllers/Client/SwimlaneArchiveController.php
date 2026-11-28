<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\Client;
use App\Models\Swimlane;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Archive and restore a swimlane (ADR-7). Board administrators only (ADR-17). Its cards stay with it and come back when it is restored, at the
 * right-hand end of the board.
 */
class SwimlaneArchiveController extends Controller
{
    public function store(Client $client, Board $board, Swimlane $swimlane): RedirectResponse
    {
        Gate::authorize('manageStructure', $board);

        if (! $swimlane->isArchived()) {
            $swimlane->forceFill(['archived_at' => now()])->save();
        }

        return redirect()
            ->route('client.boards.show', ['board' => $board])
            ->with('status', "Archived {$swimlane->name}. Restore it from Archived swimlanes below the board.");
    }

    public function destroy(Client $client, Board $board, Swimlane $swimlane): RedirectResponse
    {
        Gate::authorize('manageStructure', $board);

        if ($swimlane->isArchived()) {
            DB::transaction(function () use ($swimlane): void {
                $swimlane->archived_at = null;
                $swimlane->placeAtEnd();
                $swimlane->save();
            });
        }

        return redirect()
            ->route('client.boards.show', ['board' => $board])
            ->with('status', "Restored {$swimlane->name}.");
    }
}

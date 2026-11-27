<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\Client;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Archive and restore a board (ADR-7: archive instead of delete).
 */
class BoardArchiveController extends Controller
{
    public function store(Client $client, Board $board): RedirectResponse
    {
        Gate::authorize('archive', $board);

        if (! $board->isArchived()) {
            $board->forceFill(['archived_at' => now()])->save();
        }

        return redirect()
            ->route('client.boards.index')
            ->with('status', "Archived {$board->name}. You can restore it from the archived boards below.");
    }

    public function destroy(Client $client, Board $board): RedirectResponse
    {
        Gate::authorize('restore', $board);

        $board->forceFill(['archived_at' => null])->save();

        return redirect()
            ->route('client.boards.show', ['board' => $board])
            ->with('status', "Restored {$board->name}.");
    }
}

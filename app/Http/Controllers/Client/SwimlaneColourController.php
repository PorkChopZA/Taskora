<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\Client\SwimlaneColoursRequest;
use App\Models\Board;
use App\Models\Client;
use App\Models\Swimlane;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Set the header colour of a board's swimlanes, from the Swimlanes tab of Board settings. Board administrators
 * only (ADR-17). Only this board's unarchived swimlanes change; other ids in the form are ignored.
 */
class SwimlaneColourController extends Controller
{
    public function __invoke(SwimlaneColoursRequest $request, Client $client, Board $board): RedirectResponse
    {
        Gate::authorize('manageStructure', $board);

        /** @var array<string, string|null> $colours */
        $colours = $request->validated('colours');

        DB::transaction(function () use ($board, $colours): void {
            $board->swimlanes()->active()->whereKey(array_keys($colours))->get()
                ->each(fn (Swimlane $swimlane) => $swimlane->update(['colour' => $colours[$swimlane->id]]));
        });

        return redirect()
            ->to(route('client.boards.edit', ['board' => $board]).'#swimlanes')
            ->with('status', 'Saved the swimlane colours.');
    }
}

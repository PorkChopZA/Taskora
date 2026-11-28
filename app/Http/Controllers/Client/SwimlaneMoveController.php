<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\Client\MoveSwimlaneRequest;
use App\Models\Board;
use App\Models\Client;
use App\Models\Swimlane;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Reorder a swimlane on its board (ADR-7). Board administrators only (ADR-17). Answers JSON for drag and drop, and redirects for forms.
 */
class SwimlaneMoveController extends Controller
{
    public function __invoke(MoveSwimlaneRequest $request, Client $client, Board $board, Swimlane $swimlane): JsonResponse|RedirectResponse
    {
        Gate::authorize('manageStructure', $board);
        abort_if($swimlane->isArchived(), 404);

        DB::transaction(function () use ($request, $swimlane): void {
            $swimlane->placeBetween($request->neighbour('previous_swimlane_id'), $request->neighbour('next_swimlane_id'));
            $swimlane->save();
        });

        if ($request->expectsJson()) {
            return response()->json(['id' => $swimlane->getKey(), 'position' => $swimlane->position]);
        }

        return redirect()
            ->route('client.boards.show', ['board' => $board])
            ->with('status', "Moved {$swimlane->name}.");
    }
}

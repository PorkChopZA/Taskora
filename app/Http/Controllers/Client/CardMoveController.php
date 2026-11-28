<?php

namespace App\Http\Controllers\Client;

use App\Enums\ActivityType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Client\MoveCardRequest;
use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Move a card within or between swimlanes on its board (ADR-7). The server decides the position. Answers
 * JSON for drag and drop (Phase 5), and redirects for the Move to menu.
 */
class CardMoveController extends Controller
{
    public function __invoke(MoveCardRequest $request, Client $client, Board $board, Card $card): JsonResponse|RedirectResponse
    {
        Gate::authorize('updateContents', $board);
        abort_if($card->isArchived(), 404);

        $swimlane = $request->targetSwimlane();

        DB::transaction(function () use ($request, $card, $swimlane): void {
            $from = $card->swimlane;
            $card->swimlane_id = $swimlane->getKey();

            match (true) {
                $request->input('position') === 'top' => $card->placeAtStart(),
                $request->input('position') === 'bottom' => $card->placeAtEnd(),
                default => $card->placeBetween($request->neighbour('previous_card_id'), $request->neighbour('next_card_id')),
            };

            $card->save();

            // Reordering within a swimlane isn't logged; moving to another swimlane is (ADR-12).
            if (! $from->is($swimlane)) {
                $card->recordActivity(ActivityType::Moved, $request->user(), ['from' => $from->name, 'to' => $swimlane->name]);
            }
        });

        if ($request->expectsJson()) {
            return response()->json([
                'id' => $card->getKey(),
                'swimlane_id' => $card->swimlane_id,
                'position' => $card->position,
                'status' => "Moved {$card->title} to {$swimlane->name}.",
            ]);
        }

        return $this->backToCard($request, $board, $card)
            ->with('status', "Moved {$card->title} to {$swimlane->name}.");
    }
}

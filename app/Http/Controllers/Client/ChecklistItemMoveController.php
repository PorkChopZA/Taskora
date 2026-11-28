<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\Card;
use App\Models\ChecklistItem;
use App\Models\Client;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Move a checklist item up or down one place (ADR-13, gapped positions from ADR-7). Not recorded in the
 * history, like reordering cards within a swimlane.
 */
class ChecklistItemMoveController extends Controller
{
    public function __invoke(Request $request, Client $client, Board $board, Card $card, ChecklistItem $checklistItem): JsonResponse|RedirectResponse
    {
        Gate::authorize('updateContents', $board);
        abort_if($card->isArchived(), 404);

        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];

        DB::transaction(function () use ($card, $checklistItem, $direction): void {
            $items = $card->checklistItems()->lockForUpdate()->get()->values();
            $index = $items->search(fn (ChecklistItem $item): bool => $item->is($checklistItem));

            [$previous, $next] = $direction === 'up'
                ? [$items->get($index - 2), $items->get($index - 1)]
                : [$items->get($index + 1), $items->get($index + 2)];

            if (($direction === 'up' && $index === 0) || ($direction === 'down' && $index === $items->count() - 1)) {
                return;
            }

            $checklistItem->placeBetween($previous, $next);
            $checklistItem->save();
        });

        return $this->savedOnCard($request, $board, $card, $direction === 'up' ? 'Moved up.' : 'Moved down.', '#checklist');
    }
}

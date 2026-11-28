<?php

namespace App\Http\Controllers\Client;

use App\Enums\ActivityType;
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

/**
 * A card's checklist (ADR-13): add items at the bottom, tick and untick them, and delete them. Each change is
 * recorded (ADR-12).
 */
class ChecklistItemController extends Controller
{
    public function store(Request $request, Client $client, Board $board, Card $card): JsonResponse|RedirectResponse
    {
        Gate::authorize('updateContents', $board);
        abort_if($card->isArchived(), 404);

        $request->merge(['body' => $request->string('body')->squish()->toString()]);
        $body = $request->validateWithBag('checklist', ['body' => ['required', 'string', 'max:'.ChecklistItem::MAX_LENGTH]])['body'];

        DB::transaction(function () use ($request, $card, $body): void {
            $item = (new ChecklistItem(['body' => $body]))->forceFill(['client_id' => $card->client_id, 'card_id' => $card->getKey()]);
            $item->placeAtEnd();
            $item->save();
            $card->recordActivity(ActivityType::ChecklistItemAdded, $request->user(), ['body' => $body]);
        });

        return $this->back($request, $board, $card, 'Added to the checklist.');
    }

    public function update(Request $request, Client $client, Board $board, Card $card, ChecklistItem $checklistItem): JsonResponse|RedirectResponse
    {
        Gate::authorize('updateContents', $board);
        abort_if($card->isArchived(), 404);

        $completed = $request->validate(['completed' => ['required', 'boolean']])['completed'];

        if ((bool) $completed !== $checklistItem->isCompleted()) {
            DB::transaction(function () use ($request, $card, $checklistItem, $completed): void {
                $checklistItem->forceFill(['completed_at' => $completed ? now() : null])->save();
                $card->recordActivity(
                    $completed ? ActivityType::ChecklistItemChecked : ActivityType::ChecklistItemUnchecked,
                    $request->user(),
                    ['body' => $checklistItem->body],
                );
            });
        }

        return $this->back($request, $board, $card, $completed ? 'Ticked.' : 'Unticked.');
    }

    public function destroy(Request $request, Client $client, Board $board, Card $card, ChecklistItem $checklistItem): JsonResponse|RedirectResponse
    {
        Gate::authorize('updateContents', $board);
        abort_if($card->isArchived(), 404);

        DB::transaction(function () use ($request, $card, $checklistItem): void {
            $checklistItem->delete();
            $card->recordActivity(ActivityType::ChecklistItemDeleted, $request->user(), ['body' => $checklistItem->body]);
        });

        return $this->back($request, $board, $card, 'Removed from the checklist.');
    }

    private function back(Request $request, Board $board, Card $card, string $status): JsonResponse|RedirectResponse
    {
        return $this->savedOnCard($request, $board, $card, $status, '#checklist');
    }
}

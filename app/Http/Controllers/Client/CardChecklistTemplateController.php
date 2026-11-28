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
 * Add a checklist template's items to the end of a card's checklist (ADR-19). The items are copied, so
 * later changes to the template don't touch the card. One log entry is written (ADR-12).
 */
class CardChecklistTemplateController extends Controller
{
    public function __invoke(Request $request, Client $client, Board $board, Card $card): JsonResponse|RedirectResponse
    {
        Gate::authorize('updateContents', $board);
        abort_if($card->isArchived(), 404);

        $id = $request->validateWithBag('checklist', ['checklist_template_id' => ['required', 'uuid']])['checklist_template_id'];
        $template = $client->checklistTemplates()->with('items')->findOrFail($id);

        DB::transaction(function () use ($request, $card, $template): void {
            $card->checklistItems()->lockForUpdate()->get();

            foreach ($template->items as $templateItem) {
                $item = (new ChecklistItem(['body' => $templateItem->body]))->forceFill([
                    'client_id' => $card->client_id,
                    'card_id' => $card->getKey(),
                ]);
                $item->placeAtEnd();
                $item->save();
            }

            $card->recordActivity(ActivityType::ChecklistTemplateApplied, $request->user(), [
                'name' => $template->name,
                'count' => $template->items->count(),
            ]);
        });

        $count = $template->items->count();

        return $this->savedOnCard($request, $board, $card, "Added {$template->name} ({$count} ".($count === 1 ? 'item' : 'items').') to the checklist.', '#checklist');
    }
}

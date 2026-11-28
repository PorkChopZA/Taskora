<?php

namespace App\Http\Controllers\Client;

use App\Enums\ActivityType;
use App\Enums\CardPriority;
use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Change a card's priority (ADR-20). The drawer saves as soon as the choice changes and gets JSON back. A
 * change is written to the card's log (ADR-12).
 */
class CardPriorityController extends Controller
{
    public function update(Request $request, Client $client, Board $board, Card $card): JsonResponse|RedirectResponse
    {
        Gate::authorize('updateContents', $board);
        abort_if($card->isArchived(), 404);

        $priority = CardPriority::from($request->validate(['priority' => ['required', Rule::enum(CardPriority::class)]])['priority']);
        $before = $card->priority;

        if ($priority !== $before) {
            DB::transaction(function () use ($request, $card, $before, $priority): void {
                $card->forceFill(['priority' => $priority])->save();
                $card->recordActivity(ActivityType::PriorityChanged, $request->user(), ['from' => $before->label(), 'to' => $priority->label()]);
            });
        }

        return $this->savedOnCard($request, $board, $card, "Priority set to {$priority->label()}.");
    }
}

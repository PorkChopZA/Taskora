<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Card;
use App\Models\Client;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * My tasks (ADR-11): the active cards assigned to you in this client, except those in their board's Done
 * swimlane (ADR-29) and those on boards you can no longer see (ADR-30), grouped by due date in your own time zone
 * (ADR-10).
 */
class MyTasksController extends Controller
{
    public const DUE_SOON_DAYS = 7;

    public function __invoke(Request $request, Client $client): View
    {
        $user = $request->user();
        $today = $user->localToday()->toDateString();
        $weekEnd = $user->localToday()->addDays(self::DUE_SOON_DAYS)->toDateString();

        $cards = $user->assignedCards()
            ->where('cards.client_id', $client->getKey())
            ->whereNull('cards.archived_at')
            ->notDone()
            ->whereHas('board', fn (Builder $board) => $board->active()->visibleTo($user))
            ->whereHas('swimlane', fn (Builder $swimlane) => $swimlane->active())
            ->with(['board', 'swimlane', 'assignees'])
            ->get()
            ->sortBy(fn (Card $card): string => ($card->due_on?->toDateString() ?? '9999-12-31').mb_strtolower($card->title))
            ->values();

        $groups = [
            'Overdue' => $cards->filter(fn (Card $card): bool => $card->due_on !== null && $card->due_on->toDateString() < $today),
            'Due this week' => $cards->filter(fn (Card $card): bool => $card->due_on !== null && $card->due_on->toDateString() >= $today && $card->due_on->toDateString() <= $weekEnd),
            'Later' => $cards->filter(fn (Card $card): bool => $card->due_on !== null && $card->due_on->toDateString() > $weekEnd),
            'No due date' => $cards->filter(fn (Card $card): bool => $card->due_on === null),
        ];

        return view('client.my-tasks', [
            'client' => $client,
            'today' => $user->localToday(),
            'count' => $cards->count(),
            'groups' => array_filter($groups, fn ($group): bool => $group->isNotEmpty()),
        ]);
    }
}

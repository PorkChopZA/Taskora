<?php

namespace App\Http\Controllers\Client;

use App\Enums\ActivityType;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Card;
use App\Models\CardActivity;
use App\Models\Client;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A client's home page (plan Phase 6): cards that need attention, recent changes, boards and the team,
 * and a chart of incoming cards (ADR-24), all from real data. Only active cards count: not archived, on an
 * active swimlane of an active board, and not in the board's Done swimlane (ADR-29). The incoming cards chart
 * counts every card, because it is history. Everything is limited to the boards the viewer can see (ADR-30).
 */
class HomeController extends Controller
{
    public const LIST_LIMIT = 8;

    public const DUE_SOON_DAYS = 7;

    public function __invoke(Request $request, Client $client): View
    {
        // "Today" is the viewer's local date (ADR-10); due dates are plain dates.
        $today = $request->user()->localToday()->toDateString();

        return view('client.home', [
            'incomingCards' => IncomingCardsController::chart($request, $client),
            'client' => $client,
            'today' => $request->user()->localToday(),
            'assignedToMe' => $this->activeCards($client, $request->user())
                ->whereHas('assignees', fn (Builder $assignee) => $assignee->whereKey($request->user()->getKey()))
                ->orderByRaw('due_on is null')
                ->orderBy('due_on')
                ->limit(self::LIST_LIMIT)
                ->get(),
            'overdue' => $this->activeCards($client, $request->user())
                ->where('due_on', '<', $today)
                ->orderBy('due_on')
                ->limit(self::LIST_LIMIT)
                ->get(),
            'dueSoon' => $this->activeCards($client, $request->user())
                ->whereBetween('due_on', [$today, $request->user()->localToday()->addDays(self::DUE_SOON_DAYS)->toDateString()])
                ->orderBy('due_on')
                ->limit(self::LIST_LIMIT)
                ->get(),
            'addedByMe' => $this->activeCards($client, $request->user())
                ->where('created_by', $request->user()->getKey())
                ->latest()
                ->limit(self::LIST_LIMIT)
                ->get(),
            'recentlyMoved' => CardActivity::query()
                ->whereBelongsTo($client)
                ->where('type', ActivityType::Moved)
                ->whereHas('card', fn (Builder $card) => $card->active()
                    ->notDone()
                    ->whereHas('board', fn (Builder $board) => $board->active()->visibleTo($request->user()))
                    ->whereHas('swimlane', fn (Builder $swimlane) => $swimlane->active()))
                ->with(['card.board', 'card.swimlane', 'user'])
                ->latest('created_at')
                ->limit(self::LIST_LIMIT)
                ->get(),
            'totals' => [
                'cards' => $this->activeCards($client, $request->user())->count(),
                'overdue' => $this->activeCards($client, $request->user())->where('due_on', '<', $today)->count(),
            ],
            'boards' => $client->boards()
                ->active()
                ->visibleTo($request->user())
                ->withCount(['cards' => fn (Builder $query) => $query->whereNull('cards.archived_at')->notDone()->whereHas('swimlane', fn (Builder $swimlane) => $swimlane->active())])
                ->orderBy('name')
                ->get(),
            'memberships' => $client->memberships()->with('user')->get()
                ->sortBy(fn ($membership): string => ($membership->role === Role::Admin ? '0' : '1').mb_strtolower($membership->user->name))
                ->values(),
            'openInvitations' => $client->invitations()->open()->count(),
        ]);
    }

    /**
     * @return Builder<Card>
     */
    private function activeCards(Client $client, User $viewer): Builder
    {
        return $client->cards()
            ->getQuery()
            ->active()
            ->notDone()
            ->whereHas('board', fn (Builder $board) => $board->active()->visibleTo($viewer))
            ->whereHas('swimlane', fn (Builder $swimlane) => $swimlane->active())
            ->with(['board', 'swimlane']);
    }
}

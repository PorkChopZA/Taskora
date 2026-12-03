<?php

namespace App\Http\Controllers\Client;

use App\Billing\PlanLimits;
use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriodImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Calendar: the active cards assigned to you in this client, except those in their board's Done swimlane
 * (ADR-29), on a month grid by due date in your own time zone (ADR-10, ADR-11). ?month=YYYY-MM picks the month and ?board= narrows it to one board. Weeks start on
 * Monday. Cards without a due date are listed below the grid.
 */
class CalendarController extends Controller
{
    public function __invoke(Request $request, Client $client, PlanLimits $limits): View|Response
    {
        // The Calendar comes with Standard and above (ADR-33).
        if (! $limits->has($client, 'calendar')) {
            return response()->view('client.plan-required', [
                'client' => $client,
                'title' => 'Calendar',
                'icon' => 'calendar',
                'message' => "The Calendar comes with the Standard, Pro and Team plans. {$client->name} is on {$limits->planFor($client)->name}.",
            ], 403);
        }

        $user = $request->user();
        $today = $user->localToday();
        $month = $this->month($request->query('month'), $today);
        $gridStart = $month->startOfWeek(CarbonInterface::MONDAY);
        $gridEnd = $month->endOfMonth()->endOfWeek(CarbonInterface::SUNDAY)->startOfDay();

        $boards = $client->boards()->active()->visibleTo($user)->orderBy('name')->get();
        $board = $boards->firstWhere('id', $request->query('board'));

        $dated = $this->assignedCards($user, $client, $board)
            ->whereBetween('cards.due_on', [$gridStart->toDateString(), $gridEnd->toDateString()])
            ->get();

        return view('client.calendar', [
            'client' => $client,
            'today' => $today,
            'month' => $month,
            'previousMonth' => $month->subMonth(),
            'nextMonth' => $month->addMonth(),
            'weeks' => collect(CarbonPeriodImmutable::create($gridStart, $gridEnd))->chunk(7)->map->values(),
            'cardsByDay' => $this->sortByTitle($dated)->groupBy(fn (Card $card): string => $card->due_on->toDateString()),
            'undatedCards' => $this->sortByTitle($this->assignedCards($user, $client, $board)->whereNull('cards.due_on')->get()),
            'boards' => $boards,
            'board' => $board,
        ]);
    }

    /**
     * The first day of the requested month, or of this month when none (or a malformed one) is given.
     */
    private function month(mixed $requested, CarbonImmutable $today): CarbonImmutable
    {
        if (is_string($requested) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $requested, $parts) === 1
            && (int) $parts[1] >= 2000 && (int) $parts[1] <= 2100) {
            return CarbonImmutable::create((int) $parts[1], (int) $parts[2], 1, 0, 0, 0, $today->getTimezone());
        }

        return $today->startOfMonth();
    }

    /**
     * Your active cards in this client, on active boards you can see (ADR-30) and active swimlanes, optionally on
     * one board.
     *
     * @return Builder<Card>
     */
    private function assignedCards(User $user, Client $client, ?Board $board): Builder
    {
        return $user->assignedCards()
            ->getQuery()
            ->where('cards.client_id', $client->getKey())
            ->whereNull('cards.archived_at')
            ->notDone()
            ->whereHas('board', fn (Builder $query) => $query->active()->visibleTo($user))
            ->whereHas('swimlane', fn (Builder $query) => $query->active())
            ->when($board, fn (Builder $query) => $query->where('cards.board_id', $board->getKey()))
            ->with(['board', 'swimlane']);
    }

    /**
     * @param  Collection<int, Card>  $cards
     * @return Collection<int, Card>
     */
    private function sortByTitle(Collection $cards): Collection
    {
        return $cards->sortBy(fn (Card $card): string => mb_strtolower($card->title))->values();
    }
}

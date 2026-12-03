<?php

namespace App\Http\Controllers\Client;

use App\Billing\PlanLimits;
use App\Enums\BoardIcon;
use App\Enums\CardPriority;
use App\Enums\IncomingRange;
use App\Enums\LabelColour;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Client\BoardRequest;
use App\Models\Board;
use App\Models\Card;
use App\Models\CardActivity;
use App\Models\Client;
use App\Models\Swimlane;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * A client's boards (plan Phases 3 and 4). New boards start with the To do, Doing and Done swimlanes, and
 * their creator as a board administrator (ADR-17).
 */
class BoardController extends Controller
{
    public function index(Request $request, Client $client, PlanLimits $limits): View
    {
        Gate::authorize('viewAny', [Board::class, $client]);

        $boards = $client->boards()->visibleTo($request->user())->with('creator')->orderBy('name')->get();
        $activeBoards = $boards->reject->isArchived()->values();

        return view('client.boards.index', [
            'client' => $client,
            'activeBoards' => $activeBoards,
            'archivedBoards' => $boards->filter->isArchived()->values(),
            'unfinishedCards' => self::unfinishedCardCounts($activeBoards),
            'activityTrends' => self::activityTrends($activeBoards, $request->user()),
            'boardLimitMessage' => $limits->canCreateBoard($client) ? null : $limits->boardLimitMessage($client),
        ]);
    }

    /**
     * For each board, how many changes were logged on its cards on each of the last 30 days (ADR-12's activity
     * log, every type), by day in the viewer's time zone (ADR-10). One query for all the boards together.
     *
     * @param  Collection<int, Board>  $boards
     * @return array<string, list<array{label: string, count: int}>>
     */
    private static function activityTrends(Collection $boards, User $viewer): array
    {
        $range = IncomingRange::Month;
        $starts = $range->bucketStarts(CarbonImmutable::now($viewer->timezone));

        $counts = CardActivity::query()
            ->whereIn('board_id', $boards->modelKeys())
            ->where('created_at', '>=', $starts[0]->utc())
            ->toBase()
            ->get(['board_id', 'created_at'])
            ->groupBy('board_id')
            ->map(fn (Collection $activities) => $activities
                ->countBy(fn (object $activity): string => $range->bucketStart($viewer->localTime(CarbonImmutable::parse($activity->created_at, 'UTC')))->toDateString()));

        return $boards->mapWithKeys(fn (Board $board): array => [$board->getKey() => array_map(fn (CarbonImmutable $start): array => [
            'label' => $range->bucketLabel($start),
            'count' => (int) ($counts->get($board->getKey())?->get($start->toDateString()) ?? 0),
        ], $starts)])->all();
    }

    /**
     * For each board, how many active cards in active swimlanes are not in its Done swimlane (ADR-29), and that
     * swimlane's name (null when the board has none, and then every active card counts). Two queries for all the
     * boards together.
     *
     * @param  Collection<int, Board>  $boards
     * @return array<string, array{count: int, doneSwimlane: string|null}>
     */
    private static function unfinishedCardCounts(Collection $boards): array
    {
        $doneNames = Swimlane::query()
            ->whereIn('id', $boards->pluck('done_swimlane_id')->filter()->values())
            ->pluck('name', 'id');

        $counts = Card::query()
            ->active()
            ->notDone()
            ->whereIn('board_id', $boards->modelKeys())
            ->whereHas('swimlane', fn ($swimlane) => $swimlane->active())
            ->selectRaw('board_id, count(*) as aggregate')
            ->groupBy('board_id')
            ->pluck('aggregate', 'board_id');

        return $boards->mapWithKeys(fn (Board $board): array => [$board->getKey() => [
            'count' => (int) ($counts[$board->getKey()] ?? 0),
            'doneSwimlane' => $board->done_swimlane_id !== null ? $doneNames->get($board->done_swimlane_id) : null,
        ]])->all();
    }

    public function store(BoardRequest $request, Client $client, PlanLimits $limits): RedirectResponse
    {
        Gate::authorize('create', [Board::class, $client]);

        // Plan limits (ADR-33): existing boards stay, but no more than the plan allows can be created.
        if (! $limits->canCreateBoard($client)) {
            return back()->withInput()->withErrors(['name' => $limits->boardLimitMessage($client)]);
        }

        $board = DB::transaction(function () use ($request, $client): Board {
            $board = new Board($request->validated());
            $board->forceFill(['client_id' => $client->getKey(), 'created_by' => $request->user()->getKey()])->save();
            $board->admins()->attach($request->user()->getKey(), ['client_id' => $client->getKey()]);
            $board->addMember($request->user());

            foreach (Swimlane::DEFAULT_NAMES as $index => $name) {
                $swimlane = $board->swimlanes()->make(['name' => $name]);
                $swimlane->forceFill(['client_id' => $client->getKey(), 'position' => ($index + 1) * Swimlane::POSITION_GAP])->save();

                if ($name === Swimlane::DEFAULT_DONE_NAME) {
                    $board->forceFill(['done_swimlane_id' => $swimlane->getKey()])->save();
                }
            }

            return $board;
        });

        return redirect()
            ->route('client.boards.show', ['board' => $board])
            ->with('status', "Created {$board->name}.");
    }

    /**
     * The board. ?archived=1 opens the archived cards drawer, and ?q= filters it by title (the drawer also
     * filters as you type when JavaScript is on). ?search=, ?priority=, ?assignee= and ?label= filter the
     * cards on the board (see boardViewData).
     */
    public function show(Request $request, Client $client, Board $board): View
    {
        Gate::authorize('view', $board);

        $data = self::boardViewData($client, $board, $request);
        $search = trim((string) $request->query('q', ''));

        if ($search !== '') {
            $data['archivedCards'] = $data['archivedCards']
                ->filter(fn (Card $card): bool => str_contains(mb_strtolower($card->title), mb_strtolower($search)))
                ->values();
        }

        return view('client.boards.show', $data + [
            'openCard' => null,
            'timeline' => collect(),
            'showArchivedCards' => $request->boolean('archived'),
            'archivedSearch' => $search,
        ]);
    }

    /**
     * Everything the board page needs: active swimlanes left to right with their active cards top to
     * bottom, plus the archived swimlanes and cards that can be restored. The request's card filters are
     * applied by marking the cards that don't match as hidden; they stay on the page so that the browser
     * can filter as you type, and so that drag and drop still sees every card's neighbours.
     *
     * @return array<string, mixed>
     */
    public static function boardViewData(Client $client, Board $board, ?Request $request = null): array
    {
        $swimlanes = $board->swimlanes()
            ->orderBy('position')
            ->with(['cards' => fn ($query) => $query->active()->orderBy('position')
                ->with(['assignees', 'labels'])
                ->withCount(['attachments', 'checklistItems', 'checklistItems as completed_checklist_items_count' => fn ($items) => $items->whereNotNull('completed_at')])])
            ->get();

        $activeSwimlanes = $swimlanes->reject->isArchived()->values();
        $labels = $board->labels()->get();
        $members = $board->people();
        $filters = self::cardFilters($request, $labels->modelKeys(), $members->pluck('id')->all());

        return [
            'client' => $client,
            'board' => $board,
            'swimlanes' => $activeSwimlanes,
            'archivedSwimlanes' => $swimlanes->filter->isArchived()->values(),
            'archivedCards' => $board->cards()->whereNotNull('archived_at')->with('swimlane')->latest('archived_at')->get(),
            'labels' => $labels,
            'members' => $members,
            'cardFilters' => $filters,
            'hiddenCardIds' => $activeSwimlanes->flatMap->cards
                ->reject(fn (Card $card): bool => self::cardMatchesFilters($card, $filters))
                ->pluck('id')
                ->all(),
        ];
    }

    /**
     * The board's card filters from the query string. Values that don't fit this board (an unknown priority,
     * label or member) are ignored. The assignee is a member's ID, or "none" for cards nobody is assigned to.
     *
     * @param  list<string>  $labelIds
     * @param  list<string>  $memberIds
     * @return array{search: string, priority: CardPriority|null, assignee: string|null, label: string|null}
     */
    private static function cardFilters(?Request $request, array $labelIds, array $memberIds): array
    {
        $query = fn (string $key): string => is_string($value = $request?->query($key)) ? $value : '';
        $assignee = $query('assignee');
        $label = $query('label');

        return [
            'search' => trim($query('search')),
            'priority' => CardPriority::tryFrom($query('priority')),
            'assignee' => $assignee === 'none' || in_array($assignee, $memberIds, true) ? $assignee : null,
            'label' => in_array($label, $labelIds, true) ? $label : null,
        ];
    }

    /**
     * Whether a card passes every filter. The search matches the title, or the card's number with or without
     * its #, ignoring case. resources/js/app.js matches the same way in the browser.
     *
     * @param  array{search: string, priority: CardPriority|null, assignee: string|null, label: string|null}  $filters
     */
    private static function cardMatchesFilters(Card $card, array $filters): bool
    {
        if ($filters['search'] !== '' && ! str_contains(self::cardSearchText($card), mb_strtolower($filters['search']))) {
            return false;
        }

        if ($filters['priority'] !== null && $card->priority !== $filters['priority']) {
            return false;
        }

        if ($filters['assignee'] === 'none' && $card->assignees->isNotEmpty()) {
            return false;
        }

        if ($filters['assignee'] !== null && $filters['assignee'] !== 'none' && ! $card->assignees->contains('id', $filters['assignee'])) {
            return false;
        }

        return $filters['label'] === null || $card->labels->contains('id', $filters['label']);
    }

    /**
     * The text a card's search matches against: its title and its number, lower-cased. The card face
     * (card-face.blade.php) writes the same text for the browser's filter.
     */
    private static function cardSearchText(Card $card): string
    {
        return mb_strtolower($card->title).' #'.$card->number;
    }

    public function edit(Client $client, Board $board, PlanLimits $limits): View
    {
        Gate::authorize('update', $board);

        // Members not kept on an over-limit plan can't be added to boards or made board administrators (ADR-34).
        $unkeptIds = $limits->unkeptMemberIds($client);

        $admins = $board->admins()->get();
        $boardMembers = $board->members()->get();

        return view('client.boards.edit', [
            'client' => $client,
            'board' => $board,
            'labels' => $board->labels()->get(),
            'colours' => LabelColour::cases(),
            'icons' => BoardIcon::cases(),
            'swimlanes' => $board->swimlanes()->orderBy('position')->get()
                ->filter(fn (Swimlane $swimlane): bool => ! $swimlane->isArchived() || $swimlane->is($board->doneSwimlane))
                ->values(),
            'admins' => $admins,
            'boardMembers' => $boardMembers,
            'clientAdmins' => $client->memberships()->where('role', Role::Admin)->with('user')->get()->pluck('user')
                ->sortBy(fn ($user): string => mb_strtolower($user->name))
                ->values(),
            'candidateMembers' => $client->memberships()
                ->where('role', Role::Member)
                ->whereNotIn('user_id', $boardMembers->modelKeys())
                ->whereNotIn('user_id', $unkeptIds)
                ->with('user')
                ->get()
                ->pluck('user')
                ->sortBy(fn ($user): string => mb_strtolower($user->name))
                ->values(),
            'candidateAdmins' => $client->memberships()
                ->where('role', Role::Member)
                ->whereNotIn('user_id', $admins->modelKeys())
                ->whereNotIn('user_id', $unkeptIds)
                ->with('user')
                ->get()
                ->pluck('user')
                ->sortBy(fn ($user): string => mb_strtolower($user->name))
                ->values(),
        ]);
    }

    public function update(BoardRequest $request, Client $client, Board $board): RedirectResponse
    {
        Gate::authorize('update', $board);

        $board->update($request->validated());

        return redirect()
            ->route('client.boards.show', ['board' => $board])
            ->with('status', "Saved {$board->name}.");
    }
}

<?php

namespace App\Http\Controllers\Client;

use App\Enums\BoardIcon;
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
    public function index(Request $request, Client $client): View
    {
        Gate::authorize('viewAny', [Board::class, $client]);

        $boards = $client->boards()->with('creator')->orderBy('name')->get();
        $activeBoards = $boards->reject->isArchived()->values();

        return view('client.boards.index', [
            'client' => $client,
            'activeBoards' => $activeBoards,
            'archivedBoards' => $boards->filter->isArchived()->values(),
            'unfinishedCards' => self::unfinishedCardCounts($activeBoards),
            'activityTrends' => self::activityTrends($activeBoards, $request->user()),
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

    public function store(BoardRequest $request, Client $client): RedirectResponse
    {
        Gate::authorize('create', [Board::class, $client]);

        $board = DB::transaction(function () use ($request, $client): Board {
            $board = new Board($request->validated());
            $board->forceFill(['client_id' => $client->getKey(), 'created_by' => $request->user()->getKey()])->save();
            $board->admins()->attach($request->user()->getKey(), ['client_id' => $client->getKey()]);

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
     * filters as you type when JavaScript is on).
     */
    public function show(Request $request, Client $client, Board $board): View
    {
        Gate::authorize('view', $board);

        $data = self::boardViewData($client, $board);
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
     * bottom, plus the archived swimlanes and cards that can be restored.
     *
     * @return array<string, mixed>
     */
    public static function boardViewData(Client $client, Board $board): array
    {
        $swimlanes = $board->swimlanes()
            ->orderBy('position')
            ->with(['cards' => fn ($query) => $query->active()->orderBy('position')
                ->with(['assignees', 'labels'])
                ->withCount(['checklistItems', 'checklistItems as completed_checklist_items_count' => fn ($items) => $items->whereNotNull('completed_at')])])
            ->get();

        return [
            'client' => $client,
            'board' => $board,
            'swimlanes' => $swimlanes->reject->isArchived()->values(),
            'archivedSwimlanes' => $swimlanes->filter->isArchived()->values(),
            'archivedCards' => $board->cards()->whereNotNull('archived_at')->with('swimlane')->latest('archived_at')->get(),
            'labels' => $board->labels()->get(),
            'members' => $client->memberships()->with('user')->get()->pluck('user')->sortBy(fn ($user): string => mb_strtolower($user->name))->values(),
        ];
    }

    public function edit(Client $client, Board $board): View
    {
        Gate::authorize('update', $board);

        $admins = $board->admins()->get();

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
            'candidateAdmins' => $client->memberships()
                ->where('role', Role::Member)
                ->whereNotIn('user_id', $admins->modelKeys())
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

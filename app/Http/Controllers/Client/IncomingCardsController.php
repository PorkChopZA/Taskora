<?php

namespace App\Http\Controllers\Client;

use App\Enums\IncomingRange;
use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * The Overview's incoming cards chart on its own (ADR-24), for app.js to swap in when a filter changes. The
 * Overview renders the same partial with chart() on first load.
 *
 * "All cards" counts cards when they were created; "Assigned to me" counts cards when they were assigned to the
 * viewer. Both count cards archived since, but only on active boards the viewer can see (ADR-30).
 */
class IncomingCardsController extends Controller
{
    public const SCOPE_ALL = 'all';

    public const SCOPE_MINE = 'mine';

    public function __invoke(Request $request, Client $client): View
    {
        return view('client.incoming-cards', self::chart($request, $client));
    }

    /**
     * The chart's filters (from the query string, falling back to the defaults) and its points.
     *
     * @return array{client: Client, range: IncomingRange, board: ?Board, scope: string, boards: Collection<int, Board>, points: list<array{label: string, axisLabel: ?string, count: int}>, total: int, from: CarbonImmutable, to: CarbonImmutable}
     */
    public static function chart(Request $request, Client $client): array
    {
        $user = $request->user();
        $range = IncomingRange::tryFrom((string) $request->query('range')) ?? IncomingRange::Day;
        $scope = $request->query('scope') === self::SCOPE_MINE ? self::SCOPE_MINE : self::SCOPE_ALL;
        $boards = $client->boards()->active()->visibleTo($user)->orderBy('name')->get();
        $boardId = (string) $request->query('board');
        $board = Str::isUuid($boardId) ? $boards->firstWhere('id', $boardId) : null;

        $starts = $range->bucketStarts(CarbonImmutable::now($user->timezone));
        $since = $starts[0]->utc();

        $times = $scope === self::SCOPE_MINE
            ? $user->assignedCards()
                ->where('cards.client_id', $client->getKey())
                ->wherePivot('created_at', '>=', $since)
                ->whereHas('board', fn (Builder $query) => $query->active()->visibleTo($user))
                ->when($board, fn (Builder $query) => $query->where('cards.board_id', $board->getKey()))
                ->get(['cards.id'])
                ->map(fn (Card $card) => $card->pivot->created_at)
            : $client->cards()
                ->where('created_at', '>=', $since)
                ->whereHas('board', fn (Builder $query) => $query->active()->visibleTo($user))
                ->when($board, fn (Builder $query) => $query->where('board_id', $board->getKey()))
                ->pluck('created_at');

        $points = self::points($range, $user, $starts, $times);

        return [
            'client' => $client,
            'range' => $range,
            'board' => $board,
            'scope' => $scope,
            'boards' => $boards,
            'points' => $points,
            'total' => array_sum(array_column($points, 'count')),
            'from' => $starts[0],
            'to' => CarbonImmutable::now($user->timezone),
        ];
    }

    /**
     * The chart's points: how many of the times fall in each bucket, by the viewer's local time (ADR-10). The
     * platform administrators' chart (Admin\IncomingCardsController) uses the same buckets.
     *
     * @param  list<CarbonImmutable>  $starts
     * @param  Collection<int, mixed>  $times
     * @return list<array{label: string, axisLabel: ?string, count: int}>
     */
    public static function points(IncomingRange $range, User $viewer, array $starts, Collection $times): array
    {
        $counts = $times
            ->map(fn ($time): string => $range->bucketStart($viewer->localTime($time))->toIso8601String())
            ->countBy();

        $points = [];

        foreach ($starts as $index => $start) {
            $points[] = [
                'label' => $range->bucketLabel($start),
                'axisLabel' => $range->axisLabel($start, $index),
                'count' => (int) ($counts[$start->toIso8601String()] ?? 0),
            ];
        }

        return $points;
    }
}

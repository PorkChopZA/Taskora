<?php

namespace App\Http\Controllers\Admin;

use App\Enums\IncomingRange;
use App\Http\Controllers\Client\IncomingCardsController as ClientIncomingCardsController;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Board;
use App\Models\Card;
use App\Models\CardActivity;
use App\Models\Client;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * The charts for platform administrators (ADR-24's chart, across the whole platform), sharing one set of filters
 * (range, customer, board): incoming cards, counted when they were created; activity, every change in the card
 * history (ADR-12), counted when it happened; and files uploaded to cards (ADR-36), counted when they were uploaded. The dashboard renders them with chart(); app.js swaps this action's
 * partial in when a filter changes. Like the Overview's chart they count cards archived since, but only on active
 * boards; deleted customers are left out and suspended ones still count.
 */
class IncomingCardsController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('admin.incoming-cards', self::chart($request));
    }

    /**
     * The chart's filters (from the query string, falling back to the defaults) and its points.
     *
     * @return array{range: IncomingRange, client: ?Client, board: ?Board, clients: Collection<int, Client>, boards: Collection<int, Board>, points: list<array{label: string, axisLabel: ?string, count: int}>, total: int, activityPoints: list<array{label: string, axisLabel: ?string, count: int}>, activityTotal: int, uploadPoints: list<array{label: string, axisLabel: ?string, count: int}>, uploadTotal: int, uploadBytes: int, from: CarbonImmutable, to: CarbonImmutable}
     */
    public static function chart(Request $request): array
    {
        $user = $request->user();
        $range = IncomingRange::tryFrom((string) $request->query('range')) ?? IncomingRange::Day;

        $clients = Client::query()->orderBy('name')->get();
        $clientId = (string) $request->query('client');
        $client = Str::isUuid($clientId) ? $clients->firstWhere('id', $clientId) : null;

        $boards = Board::query()
            ->withoutGlobalScopes()
            ->active()
            ->whereIn('client_id', $client !== null ? [$client->getKey()] : $clients->modelKeys())
            ->orderBy('name')
            ->get();
        $boardId = (string) $request->query('board');
        $board = Str::isUuid($boardId) ? $boards->firstWhere('id', $boardId) : null;
        $client ??= $board !== null ? $clients->firstWhere('id', $board->client_id) : null;

        $starts = $range->bucketStarts(CarbonImmutable::now($user->timezone));

        // Every series counts rows on the chosen board, or on every active board of the chosen (or every remaining)
        // customer, since the start of the range.
        $onBoards = fn (Builder $query): Builder => $query->when(
            $board,
            fn (Builder $query) => $query->where('board_id', $board->getKey()),
            fn (Builder $query) => $query->whereIn('board_id', Board::query()
                ->withoutGlobalScopes()
                ->active()
                ->whereHas('client')
                ->when($client, fn (Builder $inClient) => $inClient->where('client_id', $client->getKey()))
                ->select('id')),
        );
        $filtered = fn (Builder $query): Builder => $onBoards($query->withoutGlobalScopes()->where('created_at', '>=', $starts[0]->utc()));

        $points = ClientIncomingCardsController::points($range, $user, $starts, $filtered(Card::query())->pluck('created_at'));
        $activityPoints = ClientIncomingCardsController::points($range, $user, $starts, $filtered(CardActivity::query())->pluck('created_at'));

        // Files attached to cards on those boards (ADR-36), counted when they were uploaded. Files removed since
        // are not counted, because removing one deletes its row.
        $uploads = Attachment::query()
            ->withoutGlobalScopes()
            ->where('created_at', '>=', $starts[0]->utc())
            ->whereIn('card_id', $onBoards(Card::query()->withoutGlobalScopes())->select('id'))
            ->get(['created_at', 'size_bytes']);
        $uploadPoints = ClientIncomingCardsController::points($range, $user, $starts, $uploads->pluck('created_at'));

        return [
            'range' => $range,
            'client' => $client,
            'board' => $board,
            'clients' => $clients,
            'boards' => $boards,
            'points' => $points,
            'total' => array_sum(array_column($points, 'count')),
            'activityPoints' => $activityPoints,
            'activityTotal' => array_sum(array_column($activityPoints, 'count')),
            'uploadPoints' => $uploadPoints,
            'uploadTotal' => array_sum(array_column($uploadPoints, 'count')),
            'uploadBytes' => (int) $uploads->sum('size_bytes'),
            'from' => $starts[0],
            'to' => CarbonImmutable::now($user->timezone),
        ];
    }
}

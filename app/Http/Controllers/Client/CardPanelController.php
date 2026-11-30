<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Card;
use App\Models\Client;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Just the card drawer, for app.js to open over whatever client page the user is on (the board, My tasks
 * or the Overview) without leaving it. The card is looked up through the client's own cards.
 */
class CardPanelController extends Controller
{
    public function __invoke(Request $request, Client $client, Card $card): View
    {
        $board = $card->board;
        Gate::authorize('view', $board);

        return view('client.boards.card-panel', [
            'board' => $board,
            'openCard' => $card->load('swimlane', 'creator', 'assignees', 'followers', 'labels', 'checklistItems'),
            'timeline' => CardController::timeline($card),
            'canEdit' => Gate::allows('updateContents', $board),
            'canManage' => Gate::allows('manageStructure', $board),
            'today' => $request->user()->localToday(),
            'labels' => $board->labels()->get(),
            'swimlanes' => $board->swimlanes()->active()->orderBy('position')->get(),
            'checklistTemplates' => $client->checklistTemplates()->withCount('items')->get(),
            'members' => $client->memberships()->with('user')->get()->pluck('user')->sortBy(fn ($user): string => mb_strtolower($user->name))->values(),
        ]);
    }
}

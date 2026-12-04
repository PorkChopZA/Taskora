<?php

namespace App\Http\Controllers\Client;

use App\Billing\PlanLimits;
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
    public function __invoke(Request $request, Client $client, Card $card, PlanLimits $limits): View
    {
        $board = $card->board;
        Gate::authorize('view', $board);

        return view('client.boards.card-panel', [
            'board' => $board,
            'openCard' => $card->load('swimlane', 'creator', 'assignees', 'followers', 'labels', 'checklistItems', 'attachments.uploader', 'commentRequests.requester'),
            'timeline' => CardController::timeline($card),
            'canEdit' => Gate::allows('updateContents', $board),
            'canManage' => Gate::allows('manageStructure', $board),
            'today' => $request->user()->localToday(),
            'labels' => $board->labels()->get(),
            'swimlanes' => $board->swimlanes()->active()->orderBy('position')->get(),
            'checklistTemplates' => $client->checklistTemplates()->withCount('items')->get(),
            'members' => $board->people(),
            // Attachments (ADR-36): only plans with file_uploads can add them.
            'canUpload' => $limits->has($client, 'file_uploads'),
            // Outside comment requests (ADR-39): only plans with outside_comments can send them.
            'canRequestComments' => $limits->has($client, 'outside_comments'),
        ]);
    }
}

<?php

namespace App\Http\Controllers\Client;

use App\Billing\PlanLimits;
use App\Enums\ActivityType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Client\CardRequest;
use App\Models\Board;
use App\Models\Card;
use App\Models\CardActivity;
use App\Models\CardComment;
use App\Models\Client;
use App\Models\Swimlane;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Add, open and edit cards (plan Phase 4). An open card shows as a panel over its board, at its own URL.
 */
class CardController extends Controller
{
    public function store(CardRequest $request, Client $client, Board $board, Swimlane $swimlane): RedirectResponse
    {
        Gate::authorize('updateContents', $board);
        abort_if($swimlane->isArchived(), 404);

        $card = DB::transaction(function () use ($request, $board, $swimlane): Card {
            $card = new Card($request->safe()->only(['title']));
            $card->forceFill([
                'client_id' => $board->client_id,
                'board_id' => $board->getKey(),
                'swimlane_id' => $swimlane->getKey(),
                'created_by' => $request->user()->getKey(),
            ]);
            $card->placeAtEnd();
            $card->save();
            $card->recordActivity(ActivityType::Created, $request->user(), ['swimlane' => $swimlane->name]);
            // The person who adds a card follows it (ADR-26).
            $card->addFollower($request->user());

            return $card;
        });

        return redirect()
            ->route('client.boards.show', ['board' => $board])
            ->with('status', "Added {$card->title} to {$swimlane->name}.");
    }

    /**
     * The card's own page: the board with the card open over it. Phones open cards here instead of in a drawer,
     * with ?from= set to the page they came from, so closing the card goes back there.
     */
    public function show(Request $request, Client $client, Board $board, Card $card, PlanLimits $limits): View
    {
        Gate::authorize('view', $board);

        return view('client.boards.show', BoardController::boardViewData($client, $board, $request) + [
            'closeUrl' => $this->safeReturnTo($request, withoutCard: true, field: 'from'),
            'openCard' => $card->load('swimlane', 'creator', 'assignees', 'followers', 'labels', 'checklistItems', 'attachments.uploader', 'commentRequests.requester'),
            'timeline' => self::timeline($card),
            'checklistTemplates' => $client->checklistTemplates()->withCount('items')->get(),
            // Attachments (ADR-36): only plans with file_uploads can add them.
            'canUpload' => $limits->has($client, 'file_uploads'),
            // Outside comment requests (ADR-39): only plans with outside_comments can send them.
            'canRequestComments' => $limits->has($client, 'outside_comments'),
        ]);
    }

    /**
     * The card's comments and activity in one list, newest first (ADR-12). "Commented" entries are left out,
     * because the comment itself is shown, except a comment from someone outside the client, which the Logs list too
     * (ADR-38).
     *
     * @return Collection<int, CardComment|CardActivity>
     */
    public static function timeline(Card $card): Collection
    {
        $comments = $card->comments()->with('author', 'commentRequest')->get();
        $activities = $card->activities()->with('user')->get()
            ->reject(fn (CardActivity $activity): bool => $activity->type === ActivityType::Commented && ! $activity->isOutsideComment());

        return $comments->toBase()->merge($activities)
            ->sortByDesc(fn ($entry): string => $entry->created_at->format('Y-m-d H:i:s.u').$entry->getKey())
            ->values();
    }

    public function update(CardRequest $request, Client $client, Board $board, Card $card): RedirectResponse
    {
        Gate::authorize('updateContents', $board);
        abort_if($card->isArchived(), 404);

        DB::transaction(function () use ($request, $card): void {
            $before = ['title' => $card->title, 'description' => $card->description, 'due_on' => $card->due_on?->toDateString()];
            $card->update($request->validated());
            $user = $request->user();

            if ($card->title !== $before['title']) {
                $card->recordActivity(ActivityType::Renamed, $user, ['from' => $before['title'], 'to' => $card->title]);
            }

            if ($card->description !== $before['description']) {
                $card->recordActivity(ActivityType::DescriptionChanged, $user);
            }

            $dueOn = $card->due_on?->toDateString();

            if ($dueOn !== $before['due_on']) {
                $dueOn === null
                    ? $card->recordActivity(ActivityType::DueDateCleared, $user, ['from' => $before['due_on']])
                    : $card->recordActivity(ActivityType::DueDateSet, $user, ['due_on' => $card->due_on->format('j M Y')]);
            }
        });

        return $this->backToCard($request, $board, $card)
            ->with('status', "Saved {$card->title}.");
    }
}

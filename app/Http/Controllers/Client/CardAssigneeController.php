<?php

namespace App\Http\Controllers\Client;

use App\Billing\PlanLimits;
use App\Enums\ActivityType;
use App\Http\Controllers\Controller;
use App\Mail\CardAssignedMail;
use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Assign people to a card and unassign them (ADR-11). Only members of the card's client who can see its board
 * (ADR-30) can be assigned.
 * Someone assigned by another person gets an email; assigning yourself or unassigning sends nothing.
 */
class CardAssigneeController extends Controller
{
    public function store(Request $request, Client $client, Board $board, Card $card, PlanLimits $limits): RedirectResponse
    {
        Gate::authorize('updateContents', $board);
        abort_if($card->isArchived(), 404);

        $validated = $request->validate(['user_id' => ['required', 'uuid']]);

        $membership = $client->memberships()->where('user_id', $validated['user_id'])->with('user')->first();

        if ($membership === null) {
            throw ValidationException::withMessages(['user_id' => "Only members of {$client->name} can be assigned."]);
        }

        $assignee = $membership->user;

        if (! $board->isVisibleTo($assignee)) {
            throw ValidationException::withMessages(['user_id' => "{$assignee->name} doesn't have access to {$board->name}."]);
        }

        if (in_array($assignee->getKey(), $limits->unkeptMemberIds($client), true)) {
            throw ValidationException::withMessages(['user_id' => "{$assignee->name} isn't kept on {$client->name}'s plan, so they can't be assigned cards."]);
        }

        if ($card->assignees()->whereKey($assignee->getKey())->exists()) {
            throw ValidationException::withMessages(['user_id' => "{$assignee->name} is already assigned."]);
        }

        DB::transaction(function () use ($request, $client, $card, $assignee): void {
            $card->assignees()->attach($assignee->getKey(), ['client_id' => $client->getKey()]);
            $card->recordActivity(ActivityType::Assigned, $request->user(), ['name' => $assignee->name]);
        });

        if (! $assignee->is($request->user())) {
            Mail::to($assignee)->queue(new CardAssignedMail($card, $request->user()));
        }

        return $this->backToCard($request, $board, $card)
            ->with('status', "Assigned {$assignee->name}.");
    }

    public function destroy(Request $request, Client $client, Board $board, Card $card, User $assignee): RedirectResponse
    {
        Gate::authorize('updateContents', $board);

        DB::transaction(function () use ($request, $card, $assignee): void {
            $card->assignees()->detach($assignee->getKey());
            $card->recordActivity(ActivityType::Unassigned, $request->user(), ['name' => $assignee->name]);
        });

        return $this->backToCard($request, $board, $card)
            ->with('status', "Unassigned {$assignee->name}.");
    }
}

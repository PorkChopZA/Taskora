<?php

namespace App\Http\Controllers\Client;

use App\Billing\PlanLimits;
use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\Client;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Choose which members can see and work on a board (ADR-30). Client administrators and platform administrators
 * only. Only members of the board's client can be added. Removing someone also unassigns them from the board's
 * cards, unfollows them and ends their administration of the board (Board::removeMember).
 */
class BoardMemberController extends Controller
{
    public function store(Request $request, Client $client, Board $board, PlanLimits $limits): RedirectResponse
    {
        Gate::authorize('manageMembers', $board);

        $validated = $request->validate(['user_id' => ['required', 'uuid']]);

        $membership = $client->memberships()->where('user_id', $validated['user_id'])->with('user')->first();

        if ($membership === null) {
            throw ValidationException::withMessages(['member_id' => "Only members of {$client->name} can be given access to its boards."]);
        }

        $member = $membership->user;

        if (in_array($member->getKey(), $limits->unkeptMemberIds($client), true)) {
            throw ValidationException::withMessages(['member_id' => "{$member->name} isn't kept on {$client->name}'s plan, so they can't be given access to boards."]);
        }

        if ($board->members()->whereKey($member->getKey())->exists()) {
            throw ValidationException::withMessages(['member_id' => "{$member->name} already has access to {$board->name}."]);
        }

        $board->addMember($member);

        return redirect()
            ->to(route('client.boards.edit', ['board' => $board]).'#access')
            ->with('status', "{$member->name} now has access to {$board->name}.");
    }

    public function destroy(Client $client, Board $board, User $member): RedirectResponse
    {
        Gate::authorize('manageMembers', $board);

        $board->removeMember($member);

        return redirect()
            ->to(route('client.boards.edit', ['board' => $board]).'#access')
            ->with('status', "{$member->name} no longer has access to {$board->name}.");
    }
}

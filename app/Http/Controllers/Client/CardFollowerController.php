<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Follow and unfollow cards (ADR-26). Any member who can see the board follows or unfollows a card for
 * themselves; adding or removing someone else needs the right to change the card. Only members of the card's
 * client who can see its board (ADR-30) can follow. Following isn't logged and sends no email.
 */
class CardFollowerController extends Controller
{
    public function store(Request $request, Client $client, Board $board, Card $card): RedirectResponse
    {
        abort_if($card->isArchived(), 404);

        $validated = $request->validate(['follower_id' => ['nullable', 'uuid']]);
        $userId = $validated['follower_id'] ?? $request->user()->getKey();
        $isSelf = $userId === $request->user()->getKey();

        Gate::authorize($isSelf ? 'view' : 'updateContents', $board);

        $membership = $client->memberships()->where('user_id', $userId)->with('user')->first();

        if ($membership === null) {
            throw ValidationException::withMessages(['follower_id' => "Only members of {$client->name} can follow cards."]);
        }

        $follower = $membership->user;

        if (! $board->isVisibleTo($follower)) {
            throw ValidationException::withMessages(['follower_id' => "{$follower->name} doesn't have access to {$board->name}."]);
        }

        if ($card->followers()->whereKey($follower->getKey())->exists()) {
            throw ValidationException::withMessages(['follower_id' => $isSelf ? 'You already follow this card.' : "{$follower->name} already follows this card."]);
        }

        $card->addFollower($follower);

        return $this->backToCard($request, $board, $card)
            ->with('status', $isSelf ? "You're following {$card->title}." : "{$follower->name} now follows {$card->title}.");
    }

    public function destroy(Request $request, Client $client, Board $board, Card $card, User $follower): RedirectResponse
    {
        $isSelf = $follower->is($request->user());

        Gate::authorize($isSelf ? 'view' : 'updateContents', $board);

        $card->followers()->detach($follower->getKey());

        return $this->backToCard($request, $board, $card)
            ->with('status', $isSelf ? "You've unfollowed {$card->title}." : "{$follower->name} no longer follows {$card->title}.");
    }
}

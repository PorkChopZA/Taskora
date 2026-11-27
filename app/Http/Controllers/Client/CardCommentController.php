<?php

namespace App\Http\Controllers\Client;

use App\Enums\ActivityType;
use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\Card;
use App\Models\CardComment;
use App\Models\Client;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Add, edit and delete comments on a card (ADR-12). Comments are plain text. Deleting keeps the row
 * (soft delete) but hides it.
 */
class CardCommentController extends Controller
{
    public function store(Request $request, Client $client, Board $board, Card $card): RedirectResponse
    {
        Gate::authorize('updateContents', $board);
        abort_if($card->isArchived(), 404);

        $body = $this->validatedBody($request);

        DB::transaction(function () use ($request, $card, $body): void {
            $comment = (new CardComment(['body' => $body]))->forceFill([
                'client_id' => $card->client_id,
                'card_id' => $card->getKey(),
                'user_id' => $request->user()->getKey(),
            ]);
            $comment->save();
            $card->recordActivity(ActivityType::Commented, $request->user(), ['comment_id' => $comment->getKey()]);
        });

        return redirect()
            ->to(route('client.boards.cards.show', ['board' => $board, 'card' => $card]).'#activity')
            ->with('status', 'Comment added.');
    }

    public function update(Request $request, Client $client, Board $board, Card $card, CardComment $comment): RedirectResponse
    {
        Gate::authorize('updateContents', $board);
        Gate::authorize('update', $comment);

        $comment->forceFill(['body' => $this->validatedBody($request), 'edited_at' => now()])->save();

        return redirect()
            ->to(route('client.boards.cards.show', ['board' => $board, 'card' => $card]).'#activity')
            ->with('status', 'Comment updated.');
    }

    public function destroy(Client $client, Board $board, Card $card, CardComment $comment): RedirectResponse
    {
        Gate::authorize('updateContents', $board);
        Gate::authorize('delete', $comment);

        $comment->delete();

        return redirect()
            ->to(route('client.boards.cards.show', ['board' => $board, 'card' => $card]).'#activity')
            ->with('status', 'Comment deleted.');
    }

    private function validatedBody(Request $request): string
    {
        $request->merge(['body' => $request->string('body')->trim()->toString()]);

        return $request->validate(['body' => ['required', 'string', 'max:'.CardComment::MAX_LENGTH]])['body'];
    }
}

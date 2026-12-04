<?php

namespace App\Http\Controllers;

use App\Billing\PlanLimits;
use App\Enums\ActivityType;
use App\Mail\CommentRequestAnsweredMail;
use App\Models\CardComment;
use App\Models\CommentRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpFoundation\Response;

/**
 * The page someone outside the client opens from a comment request email (ADR-38). No sign-in: the token in the link
 * is the key. It shows the sender's reason and only the parts of the card the sender ticked, and takes one comment.
 * After that the page is read-only, and the person who asked is emailed. An unknown, expired or revoked link, an archived card or board, and a suspended
 * or read-only client all get the same "no longer available" page.
 */
class CommentRequestPageController extends Controller
{
    public function show(string $token, PlanLimits $limits): Response
    {
        $commentRequest = CommentRequest::findByToken($token);

        if ($commentRequest === null || ! $commentRequest->isOpen($limits)) {
            return $this->unavailable();
        }

        $card = $commentRequest->card()->withoutGlobalScopes()->firstOrFail();

        return $this->private(response()->view('comment-requests.show', [
            'commentRequest' => $commentRequest->load('requester', 'client', 'comment'),
            'card' => $card,
            'token' => $token,
            'comments' => $commentRequest->show_comments
                ? $card->comments()->withoutGlobalScopes()->whereNull('deleted_at')
                    ->where('created_at', '<', $commentRequest->created_at)
                    ->with('author', 'commentRequest')
                    ->oldest()
                    ->get()
                : collect(),
        ]));
    }

    public function store(Request $request, string $token, PlanLimits $limits): Response|RedirectResponse
    {
        $commentRequest = CommentRequest::findByToken($token);

        if ($commentRequest === null || ! $commentRequest->isOpen($limits)) {
            return $this->unavailable();
        }

        $request->merge(['body' => $request->string('body')->trim()->toString()]);
        $body = $request->validate(['body' => ['required', 'string', 'max:'.CardComment::MAX_LENGTH]], [
            'body.required' => 'Write your comment before sending it.',
        ])['body'];

        // The row lock makes the one-comment rule hold when the form is sent twice at once.
        $added = DB::transaction(function () use ($commentRequest, $body): bool {
            $locked = CommentRequest::query()->withoutGlobalScopes()->whereKey($commentRequest->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->hasComment()) {
                return false;
            }

            $card = $locked->card()->withoutGlobalScopes()->firstOrFail();

            $comment = (new CardComment(['body' => $body]))->forceFill([
                'client_id' => $card->client_id,
                'card_id' => $card->getKey(),
                'user_id' => null,
                'comment_request_id' => $locked->getKey(),
            ]);
            $comment->save();
            $locked->forceFill(['commented_at' => now()])->save();
            // The email names the outside person in the card's Logs (ADR-38).
            $card->recordActivity(ActivityType::Commented, null, ['comment_id' => $comment->getKey(), 'outside_email' => $locked->recipient_email]);

            // Tell the person who asked, while they can still see the board (ADR-30). Queued after the commit.
            $requester = $locked->requester;

            if ($requester !== null && $card->board()->withoutGlobalScopes()->firstOrFail()->isVisibleTo($requester)) {
                Mail::to($requester)->queue(new CommentRequestAnsweredMail($card, $locked, $comment->body));
            }

            return true;
        });

        return redirect()->route('comment-requests.show', $token)->with('status', $added
            ? 'Thank you. Your comment was sent, and this card is now read-only for you.'
            : 'You have already commented on this card, so it is read-only for you.');
    }

    private function unavailable(): Response
    {
        return $this->private(response()->view('comment-requests.unavailable', status: 404));
    }

    /**
     * Keep the page out of search engines, caches and other sites' logs.
     */
    private function private(Response $response): Response
    {
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}

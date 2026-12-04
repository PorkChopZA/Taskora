<?php

namespace App\Http\Controllers\Client;

use App\Billing\PlanLimits;
use App\Enums\ActivityType;
use App\Http\Controllers\Controller;
use App\Mail\CommentRequestMail;
use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\CommentRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Ask someone outside the client for one comment on a card, and revoke a request that is still waiting (ADR-38). The
 * sender chooses what the link shows: the title, the description and the comments made so far. Sending needs the
 * plan's outside_comments feature (ADR-39).
 */
class CardCommentRequestController extends Controller
{
    public function store(Request $request, Client $client, Board $board, Card $card, PlanLimits $limits): RedirectResponse
    {
        Gate::authorize('updateContents', $board);
        abort_if($card->isArchived(), 404);

        // A plan feature (ADR-39). Requests already sent keep working after a downgrade; only new ones are refused.
        if (! $limits->has($client, 'outside_comments')) {
            throw ValidationException::withMessages([
                'recipient_email' => "Outside comments aren't included in {$client->name}'s plan. A client administrator can change the plan.",
            ])->errorBag('commentRequest');
        }

        $request->merge([
            'recipient_email' => mb_strtolower($request->string('recipient_email')->trim()->toString()),
            'reason' => $request->string('reason')->trim()->toString(),
        ]);

        $validated = $request->validateWithBag('commentRequest', [
            'recipient_email' => ['required', 'string', 'email:rfc', 'max:254'],
            'reason' => ['required', 'string', 'max:'.CommentRequest::REASON_MAX_LENGTH],
            'show_title' => ['boolean'],
            'show_description' => ['boolean'],
            'show_comments' => ['boolean'],
        ], [
            'recipient_email.required' => 'Enter the email address of the person to ask.',
            'recipient_email.email' => 'Enter a valid email address.',
            'reason.required' => 'Say why you are asking, so they know what to comment on.',
        ]);

        $token = CommentRequest::newToken();

        DB::transaction(function () use ($request, $card, $validated, $token): void {
            $commentRequest = new CommentRequest;
            $commentRequest->forceFill([
                'client_id' => $card->client_id,
                'card_id' => $card->getKey(),
                'requested_by' => $request->user()->getKey(),
                'recipient_email' => $validated['recipient_email'],
                'reason' => $validated['reason'],
                'show_title' => $request->boolean('show_title'),
                'show_description' => $request->boolean('show_description'),
                'show_comments' => $request->boolean('show_comments'),
                'token_hash' => CommentRequest::hashToken($token),
                'expires_at' => now()->addDays(CommentRequest::EXPIRES_AFTER_DAYS),
            ])->save();

            $card->recordActivity(ActivityType::CommentRequested, $request->user(), ['email' => $commentRequest->recipient_email]);

            Mail::to($commentRequest->recipient_email)->send(new CommentRequestMail($commentRequest, $token));
        });

        return $this->backToCard($request, $board, $card, '#comments')
            ->with('status', "Asked {$validated['recipient_email']} for a comment.");
    }

    public function destroy(Request $request, Client $client, Board $board, Card $card, CommentRequest $commentRequest): RedirectResponse
    {
        Gate::authorize('revoke', $commentRequest);

        DB::transaction(function () use ($request, $card, $commentRequest): void {
            $commentRequest->forceFill(['revoked_at' => now()])->save();
            $card->recordActivity(ActivityType::CommentRequestRevoked, $request->user(), ['email' => $commentRequest->recipient_email]);
        });

        return $this->backToCard($request, $board, $card, '#comments')
            ->with('status', "Revoked the comment request to {$commentRequest->recipient_email}.");
    }
}

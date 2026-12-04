<?php

namespace App\Policies;

use App\Models\CommentRequest;
use App\Models\User;

/**
 * Outside comment requests (ADR-38). Sending one needs BoardPolicy::updateContents (checked in
 * CardCommentRequestController). Whoever sent a request revokes it while it waits, and so do the board's
 * administrators (BoardPolicy::manageStructure).
 */
class CommentRequestPolicy
{
    public function revoke(User $user, CommentRequest $commentRequest): bool
    {
        $board = $commentRequest->card->board;

        if (! $commentRequest->isWaiting() || ! $user->can('updateContents', $board)) {
            return false;
        }

        return ($commentRequest->requested_by !== null && $commentRequest->requested_by === $user->getKey())
            || $user->can('manageStructure', $board);
    }
}

<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\CardComment;
use App\Models\User;

/**
 * Card comments (ADR-12, plan Q8). Members add comments (checked with BoardPolicy::updateContents).
 * Authors edit their own; authors, the client's administrators and platform administrators delete.
 */
class CardCommentPolicy
{
    public function update(User $user, CardComment $comment): bool
    {
        return $comment->user_id !== null && $comment->user_id === $user->getKey();
    }

    public function delete(User $user, CardComment $comment): bool
    {
        return $this->update($user, $comment)
            || $user->is_platform_admin
            || $user->roleIn($comment->card->board->client) === Role::Admin;
    }
}

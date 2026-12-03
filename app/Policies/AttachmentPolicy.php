<?php

namespace App\Policies;

use App\Models\Attachment;
use App\Models\User;

/**
 * Card attachments (ADR-36). Adding needs BoardPolicy::updateContents and the plan's file_uploads feature
 * (checked in CardAttachmentController). Whoever uploaded a file deletes it, and so do the board's
 * administrators (BoardPolicy::manageStructure).
 */
class AttachmentPolicy
{
    public function delete(User $user, Attachment $attachment): bool
    {
        $board = $attachment->card->board;

        if (! $user->can('updateContents', $board)) {
            return false;
        }

        return ($attachment->uploaded_by !== null && $attachment->uploaded_by === $user->getKey())
            || $user->can('manageStructure', $board);
    }
}

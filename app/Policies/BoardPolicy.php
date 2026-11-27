<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Board;
use App\Models\Client;
use App\Models\User;

/**
 * Boards (plan Phases 3 and 4, ADR-6). Every member of a client sees and edits its boards and their
 * swimlanes and cards (plan Q3). Archiving and restoring a board is for its creator, the client's
 * administrators and platform administrators.
 */
class BoardPolicy
{
    public function viewAny(User $user, Client $client): bool
    {
        return $this->isMember($user, $client);
    }

    public function view(User $user, Board $board): bool
    {
        return $this->isMember($user, $board->client);
    }

    public function create(User $user, Client $client): bool
    {
        return $this->isMember($user, $client);
    }

    public function update(User $user, Board $board): bool
    {
        return $this->isMember($user, $board->client);
    }

    /**
     * Add, change, move and archive the board's swimlanes and cards (plan Phase 4). Archived boards are
     * read-only until restored.
     */
    public function updateContents(User $user, Board $board): bool
    {
        return ! $board->isArchived() && $this->isMember($user, $board->client);
    }

    public function archive(User $user, Board $board): bool
    {
        return $user->is_platform_admin
            || $user->roleIn($board->client) === Role::Admin
            || ($board->created_by !== null && $board->created_by === $user->getKey() && $this->isMember($user, $board->client));
    }

    public function restore(User $user, Board $board): bool
    {
        return $this->archive($user, $board);
    }

    private function isMember(User $user, Client $client): bool
    {
        return $user->is_platform_admin || $user->roleIn($client) !== null;
    }
}

<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Board;
use App\Models\Client;
use App\Models\User;

/**
 * Boards (plan Phase 3, ADR-6). Every member of a client sees and edits its boards (plan Q3). Archiving
 * and restoring is for the board's creator, the client's administrators and platform administrators.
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

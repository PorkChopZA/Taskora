<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Board;
use App\Models\Client;
use App\Models\User;

/**
 * Boards (plan Phases 3 and 4, ADR-6, ADR-17). Every member of a client sees its boards and works on
 * their cards (plan Q3). Only client administrators create boards. A board's administrators (platform
 * administrators, the client's administrators and the members listed on the board) change its settings,
 * swimlanes and labels, archive and restore its cards, and archive and restore the board itself.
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
        return $this->isClientAdmin($user, $client);
    }

    /**
     * Change the board's name and description, and open its Settings page.
     */
    public function update(User $user, Board $board): bool
    {
        return $this->isBoardAdmin($user, $board);
    }

    /**
     * Add, change, move and archive the board's cards, and work on their assignees, comments, labels and
     * checklists (plan Phase 4). Archived boards are read-only until restored.
     */
    public function updateContents(User $user, Board $board): bool
    {
        return ! $board->isArchived() && $this->isMember($user, $board->client);
    }

    /**
     * Add, rename, reorder, archive and restore swimlanes, manage the board's labels, and archive and
     * restore cards (ADR-17). Not on archived boards.
     */
    public function manageStructure(User $user, Board $board): bool
    {
        return ! $board->isArchived() && $this->isBoardAdmin($user, $board);
    }

    /**
     * Choose which members administer the board (ADR-17).
     */
    public function manageAdmins(User $user, Board $board): bool
    {
        return $this->isClientAdmin($user, $board->client);
    }

    public function archive(User $user, Board $board): bool
    {
        return $this->isBoardAdmin($user, $board);
    }

    public function restore(User $user, Board $board): bool
    {
        return $this->archive($user, $board);
    }

    private function isBoardAdmin(User $user, Board $board): bool
    {
        return $this->isClientAdmin($user, $board->client)
            || ($this->isMember($user, $board->client) && $board->isListedAdmin($user));
    }

    private function isClientAdmin(User $user, Client $client): bool
    {
        return $user->is_platform_admin || $user->roleIn($client) === Role::Admin;
    }

    private function isMember(User $user, Client $client): bool
    {
        return $user->is_platform_admin || $user->roleIn($client) !== null;
    }
}

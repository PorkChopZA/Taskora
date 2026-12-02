<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Board;
use App\Models\Client;
use App\Models\User;

/**
 * Boards (plan Phases 3 and 4, ADR-6, ADR-17, ADR-30). Platform and client administrators see every board of the
 * client; other members see, and work on the cards of, only the boards they have been given access to. Only client
 * administrators create boards and choose who has access. A board's administrators (platform
 * administrators, the client's administrators and the members listed on the board) change its settings,
 * swimlanes and labels, archive and restore its cards, and archive and restore the board itself.
 */
class BoardPolicy
{
    /**
     * Open the client's board list, which shows only the boards the user can see.
     */
    public function viewAny(User $user, Client $client): bool
    {
        return $this->isMember($user, $client);
    }

    public function view(User $user, Board $board): bool
    {
        return $board->isVisibleTo($user);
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
        return ! $board->isArchived() && $board->isVisibleTo($user);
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

    /**
     * Choose which members can see and work on the board (ADR-30).
     */
    public function manageMembers(User $user, Board $board): bool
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
            || ($board->isVisibleTo($user) && $board->isListedAdmin($user));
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

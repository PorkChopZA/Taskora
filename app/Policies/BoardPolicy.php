<?php

namespace App\Policies;

use App\Billing\PlanLimits;
use App\Enums\Role;
use App\Models\Board;
use App\Models\Client;
use App\Models\User;

/**
 * Boards (plan Phases 3 and 4, ADR-6, ADR-17, ADR-30). Platform and client administrators see every board of the
 * client; other members see, and work on the cards of, only the boards they have been given access to. Only client
 * administrators create boards and choose who has access. A board's administrators (platform
 * administrators, the client's administrators and the members listed on the board) change its settings,
 * swimlanes and labels, archive and restore its cards, and archive and restore the board itself. When the client is over
 * its plan's limits, nothing can be changed on a board that isn't kept, or by a member who isn't kept (ADR-34).
 */
class BoardPolicy
{
    public function __construct(private readonly PlanLimits $limits) {}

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
        return $this->isClientAdmin($user, $client) && $this->limits->isMemberKept($client, $user);
    }

    /**
     * Change the board's name and description, and open its Settings page.
     */
    public function update(User $user, Board $board): bool
    {
        return $this->isBoardAdmin($user, $board) && $this->isKept($user, $board);
    }

    /**
     * Add, change, move and archive the board's cards, and work on their assignees, comments, labels and
     * checklists (plan Phase 4). Archived boards are read-only until restored.
     */
    public function updateContents(User $user, Board $board): bool
    {
        return ! $board->isArchived() && $board->isVisibleTo($user) && $this->isKept($user, $board);
    }

    /**
     * Add, rename, reorder, archive and restore swimlanes, manage the board's labels, and archive and
     * restore cards (ADR-17). Not on archived boards.
     */
    public function manageStructure(User $user, Board $board): bool
    {
        return ! $board->isArchived() && $this->isBoardAdmin($user, $board) && $this->isKept($user, $board);
    }

    /**
     * Choose which members administer the board (ADR-17).
     */
    public function manageAdmins(User $user, Board $board): bool
    {
        return $this->isClientAdmin($user, $board->client) && $this->isKept($user, $board);
    }

    /**
     * Choose which members can see and work on the board (ADR-30).
     */
    public function manageMembers(User $user, Board $board): bool
    {
        return $this->isClientAdmin($user, $board->client) && $this->isKept($user, $board);
    }

    public function archive(User $user, Board $board): bool
    {
        return $this->isBoardAdmin($user, $board) && $this->isKept($user, $board);
    }

    /**
     * Restoring is refused while it would put the client over its board limit (ADR-34), so boards can't be rotated
     * past the limit by archiving and restoring.
     */
    public function restore(User $user, Board $board): bool
    {
        return $this->isBoardAdmin($user, $board)
            && $this->limits->isMemberKept($board->client, $user)
            && $this->limits->canRestoreBoard($board->client);
    }

    /**
     * The board and the user are both kept under the plan (ADR-34). Archived boards are already read-only, so only
     * the user is checked for them.
     */
    private function isKept(User $user, Board $board): bool
    {
        return $this->limits->isMemberKept($board->client, $user)
            && ($board->isArchived() || $this->limits->isBoardKept($board));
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

<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Client;
use App\Models\SupportTicket;
use App\Models\User;

/**
 * Support tickets (ADR-31). Every member of a client can open tickets. The client's administrators see and
 * comment on all of its tickets; members see and comment on only the tickets they opened. Platform
 * administrators see every ticket, through the administration pages.
 */
class SupportTicketPolicy
{
    /**
     * Open the client's Support page and open tickets there.
     */
    public function viewAny(User $user, Client $client): bool
    {
        return $user->roleIn($client) !== null;
    }

    public function create(User $user, Client $client): bool
    {
        return $user->roleIn($client) !== null;
    }

    /**
     * See the ticket and comment on it (a completed ticket still refuses comments).
     */
    public function view(User $user, SupportTicket $ticket): bool
    {
        if ($user->is_platform_admin) {
            return true;
        }

        $client = Client::query()->find($ticket->client_id);
        $role = $client === null ? null : $user->roleIn($client);

        return $role === Role::Admin || ($role !== null && $ticket->opened_by === $user->getKey());
    }
}

<?php

namespace App\Support;

use App\Enums\TicketAuthor;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use Illuminate\Support\Collection;

/**
 * A support ticket's timeline for its pages (ADR-31). The one place that leaves internal entries (notes and
 * assignments) out for the client's side, and hides administrators' names there: the client sees "Support team".
 */
class TicketTimeline
{
    public const TEAM_NAME = 'Support team';

    /**
     * @return Collection<int, SupportTicketMessage>
     */
    public static function for(SupportTicket $ticket, bool $forAdmin): Collection
    {
        return $ticket->messages()
            ->withoutGlobalScopes()
            ->with(['user', 'assignee'])
            ->get()
            ->reject(fn (SupportTicketMessage $message): bool => ! $forAdmin && $message->kind->isInternal())
            ->values();
    }

    /**
     * Who wrote an entry, as one side or the other sees it.
     */
    public static function authorName(SupportTicketMessage $message, bool $forAdmin): string
    {
        if (! $forAdmin && $message->author === TicketAuthor::Admin) {
            return self::TEAM_NAME;
        }

        return $message->user?->name ?? 'Someone';
    }
}

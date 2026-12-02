<?php

namespace App\Enums;

/**
 * An entry on a support ticket's timeline (ADR-31): a comment, a change of stage, an internal note or a change
 * of assignee. Client people never see internal entries, on the page or by email.
 */
enum TicketMessageKind: string
{
    case Comment = 'comment';
    case Status = 'status';
    case Note = 'note';
    case Assignment = 'assignment';

    public function isInternal(): bool
    {
        return $this === self::Note || $this === self::Assignment;
    }
}

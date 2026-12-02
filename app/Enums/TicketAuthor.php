<?php

namespace App\Enums;

/**
 * Which side wrote a support ticket entry (ADR-31): someone in the client, or a platform administrator.
 */
enum TicketAuthor: string
{
    case Client = 'client';
    case Admin = 'admin';
}

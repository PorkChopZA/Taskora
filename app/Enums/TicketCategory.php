<?php

namespace App\Enums;

/**
 * What a support ticket is about, chosen when it is opened (ADR-31). Platform administrators can change it.
 */
enum TicketCategory: string
{
    case Boards = 'boards';
    case Members = 'members';
    case Account = 'account';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Boards => 'Boards and cards',
            self::Members => 'Members and access',
            self::Account => 'Account and sign-in',
            self::Other => 'Something else',
        };
    }
}

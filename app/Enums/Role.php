<?php

namespace App\Enums;

/**
 * A member's role in one client (ADR-6). Abilities are checked through gates, not role names.
 */
enum Role: string
{
    case Admin = 'admin';
    case Member = 'member';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrator',
            self::Member => 'Member',
        };
    }
}

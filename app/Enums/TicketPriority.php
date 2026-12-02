<?php

namespace App\Enums;

/**
 * How urgent a support ticket is, set by platform administrators only (ADR-31). Client people never see it.
 */
enum TicketPriority: string
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';
    case Urgent = 'urgent';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * Higher comes first in the administrators' list.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Low => 0,
            self::Normal => 1,
            self::High => 2,
            self::Urgent => 3,
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Low, self::Normal => 'neutral',
            self::High => 'warning',
            self::Urgent => 'danger',
        };
    }
}

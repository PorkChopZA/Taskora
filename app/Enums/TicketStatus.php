<?php

namespace App\Enums;

/**
 * The stages of a support ticket (ADR-31). Only App\Support\SupportTickets changes them.
 */
enum TicketStatus: string
{
    case New = 'new';
    case Viewed = 'viewed';
    case InProgress = 'in_progress';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Viewed => 'Viewed',
            self::InProgress => 'In progress',
            self::Completed => 'Completed',
        };
    }

    /**
     * The chip tone the stage is shown in.
     */
    public function tone(): string
    {
        return match ($this) {
            self::New => 'warning',
            self::Viewed, self::InProgress => 'primary',
            self::Completed => 'success',
        };
    }

    /**
     * The stages still waiting for work.
     *
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::New, self::Viewed, self::InProgress];
    }
}

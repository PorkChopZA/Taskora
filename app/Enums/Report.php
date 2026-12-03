<?php

namespace App\Enums;

/**
 * The client reports (ADR-32). Client administrators open every report; they choose which members may open
 * each one (report_viewers).
 */
enum Report: string
{
    case Completed = 'completed';
    case Open = 'open';

    public function label(): string
    {
        return match ($this) {
            self::Completed => 'Completed cards',
            self::Open => 'Open cards',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Completed => 'Cards in their board\'s Done swimlane: when each was created and completed, and how long it was open.',
            self::Open => 'Cards not done yet: the swimlane each is in, when it got there, and how long it took from being created.',
        };
    }

    /**
     * The plan report level that includes this report (ADR-33): today's reports are basic.
     */
    public function planLevel(): string
    {
        return match ($this) {
            self::Completed, self::Open => 'basic',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Completed => 'check-circle',
            self::Open => 'clock',
        };
    }
}

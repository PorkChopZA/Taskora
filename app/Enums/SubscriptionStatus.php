<?php

namespace App\Enums;

/**
 * Where a client's subscription stands (ADR-33). Pending: a checkout PayFast hasn't confirmed. Active and past due
 * (in its 14-day grace) use the plan normally. Read-only keeps everything visible but refuses changes until paid.
 * Cancelled no longer counts: the client is on Free.
 */
enum SubscriptionStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case PastDue = 'past_due';
    case ReadOnly = 'read_only';
    case Cancelled = 'cancelled';

    /**
     * The statuses whose plan applies to the client.
     *
     * @return list<self>
     */
    public static function live(): array
    {
        return [self::Active, self::PastDue, self::ReadOnly];
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for payment',
            self::Active => 'Active',
            self::PastDue => 'Payment overdue',
            self::ReadOnly => 'Read-only',
            self::Cancelled => 'Cancelled',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Pending, self::PastDue => 'warning',
            self::ReadOnly => 'danger',
            self::Cancelled => 'neutral',
        };
    }
}

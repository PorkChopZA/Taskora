<?php

namespace App\Enums;

use Carbon\CarbonInterface;

/**
 * How often a subscription is charged (ADR-33).
 */
enum BillingPeriod: string
{
    case Monthly = 'monthly';
    case Yearly = 'yearly';

    public function label(): string
    {
        return match ($this) {
            self::Monthly => 'Monthly',
            self::Yearly => 'Yearly',
        };
    }

    /**
     * PayFast's frequency code (3 monthly, 6 annual; to be confirmed in the sandbox, KN-21).
     */
    public function payFastFrequency(): int
    {
        return match ($this) {
            self::Monthly => 3,
            self::Yearly => 6,
        };
    }

    public function after(CarbonInterface $start): CarbonInterface
    {
        return match ($this) {
            self::Monthly => $start->copy()->addMonthNoOverflow(),
            self::Yearly => $start->copy()->addYearNoOverflow(),
        };
    }
}

<?php

namespace App\Enums;

use Carbon\CarbonImmutable;

/**
 * The time ranges of the Overview's incoming cards chart (ADR-24): the last 24 hours by the hour, or the
 * last 7 or 30 days by the day, in the viewer's own time zone (ADR-10).
 */
enum IncomingRange: string
{
    case Day = '24h';
    case Week = '7d';
    case Month = '30d';

    public function label(): string
    {
        return match ($this) {
            self::Day => '24 Hours',
            self::Week => '7 Days',
            self::Month => '30 Days',
        };
    }

    public function bucketCount(): int
    {
        return match ($this) {
            self::Day => 24,
            self::Week => 7,
            self::Month => 30,
        };
    }

    /**
     * The start of the bucket a moment falls in, in the moment's own time zone.
     */
    public function bucketStart(CarbonImmutable $moment): CarbonImmutable
    {
        return $this === self::Day ? $moment->startOfHour() : $moment->startOfDay();
    }

    /**
     * The start of every bucket, oldest first, ending with the bucket that holds $now.
     *
     * @return list<CarbonImmutable>
     */
    public function bucketStarts(CarbonImmutable $now): array
    {
        $last = $this->bucketStart($now);
        $starts = [];

        for ($back = $this->bucketCount() - 1; $back >= 0; $back--) {
            $starts[] = $this === self::Day ? $last->subHours($back) : $last->subDays($back);
        }

        return $starts;
    }

    /**
     * The label for a bucket in a tooltip: "29 Nov, 3 PM" or "Sat 29 Nov".
     */
    public function bucketLabel(CarbonImmutable $start): string
    {
        return $this === self::Day ? $start->format('j M, g A') : $start->format('D j M');
    }

    /**
     * The x-axis label under a bucket, or null to leave it unlabelled: every 4 hours, every day, or every
     * 5 days counting back from today.
     */
    public function axisLabel(CarbonImmutable $start, int $index): ?string
    {
        return match ($this) {
            self::Day => $start->hour % 4 === 0 ? $start->format('g A') : null,
            self::Week => $start->format('D'),
            self::Month => ($this->bucketCount() - 1 - $index) % 5 === 0 ? $start->format('j M') : null,
        };
    }
}

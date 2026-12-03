<?php

namespace App\Console\Commands;

use App\Billing\Subscriptions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * The daily billing checks (ADR-33): overdue renewals start their grace period, ended grace periods make plans
 * read-only, cancelled plans end with their period, and unconfirmed checkouts are dropped. Clients back within their
 * limits forget what they chose to keep, and over-limit clients still waiting for a choice are counted (ADR-34).
 */
#[Signature('i2wt:billing')]
#[Description('Run the daily subscription checks')]
class RunBilling extends Command
{
    public function handle(Subscriptions $subscriptions): int
    {
        $counts = $subscriptions->runDaily();

        $this->info("Overdue: {$counts['overdue']}. Read-only: {$counts['read_only']}. Ended: {$counts['ended']}. Dropped checkouts: {$counts['dropped']}. Choices cleared: {$counts['cleared']}. Waiting for a choice: {$counts['need_choice']}.");

        return self::SUCCESS;
    }
}

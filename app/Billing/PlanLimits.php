<?php

namespace App\Billing;

use App\Enums\SubscriptionStatus;
use App\Models\Client;
use App\Models\Plan;
use App\Models\Subscription;

/**
 * The only place that answers plan questions for a client (ADR-33). The plan comes from the client's live
 * subscription, or Free. A null limit means unlimited; a missing key means not included (never `?? 0` on a
 * nullable limit). Over a limit, nothing is removed or locked: only adding more is refused.
 */
class PlanLimits
{
    /**
     * The subscription whose plan applies: active, past due or read-only. Pending and cancelled ones don't count.
     */
    public function subscriptionFor(Client $client): ?Subscription
    {
        return once(fn (): ?Subscription => Subscription::query()
            ->withoutGlobalScopes()
            ->where('client_id', $client->getKey())
            ->live()
            ->with('plan')
            ->latest()
            ->first());
    }

    public function planFor(Client $client): Plan
    {
        return $this->subscriptionFor($client)?->plan ?? Plan::free();
    }

    /**
     * Whether the plan includes a feature: file_uploads, calendar, team_calendar or api.
     */
    public function has(Client $client, string $feature): bool
    {
        return (bool) ($this->planFor($client)->limits[$feature] ?? false);
    }

    /**
     * The client's report level (basic, advanced or custom), or null when the plan has no reports.
     */
    public function reportsLevel(Client $client): ?string
    {
        $level = $this->planFor($client)->limits['reports'] ?? null;

        return in_array($level, Plan::REPORT_LEVELS, true) ? $level : null;
    }

    public function hasReports(Client $client, string $level = 'basic'): bool
    {
        $current = $this->reportsLevel($client);

        return $current !== null && array_search($current, Plan::REPORT_LEVELS, true) >= array_search($level, Plan::REPORT_LEVELS, true);
    }

    /**
     * How many active boards the plan allows, or null for unlimited. Archived boards don't count.
     */
    public function maxBoards(Client $client): ?int
    {
        return $this->countLimit($this->planFor($client), 'max_boards');
    }

    public function boardCount(Client $client): int
    {
        return $client->boards()->withoutGlobalScopes()->where('client_id', $client->getKey())->whereNull('archived_at')->count();
    }

    public function canCreateBoard(Client $client): bool
    {
        $max = $this->maxBoards($client);

        return $max === null || $this->boardCount($client) < $max;
    }

    /**
     * How many people the client may have: the plan's member limit, or on a plan bought per member (Team) the
     * members paid for (at least those included). Null for unlimited.
     */
    public function memberCapacity(Client $client): ?int
    {
        $plan = $this->planFor($client);

        if ($plan->chargesPerMember()) {
            $subscription = $this->subscriptionFor($client);

            return max($plan->included_members, (int) $subscription?->members);
        }

        return $this->countLimit($plan, 'max_members');
    }

    /**
     * People in the client plus open invitations, which hold a place until they expire.
     */
    public function peopleCount(Client $client): int
    {
        return $client->memberships()->count() + $client->invitations()->open()->count();
    }

    public function canAddMember(Client $client): bool
    {
        $capacity = $this->memberCapacity($client);

        return $capacity === null || $this->peopleCount($client) < $capacity;
    }

    /**
     * Why another board can't be created, for the Boards page.
     */
    public function boardLimitMessage(Client $client): string
    {
        $plan = $this->planFor($client);
        $max = (int) $this->maxBoards($client);

        return "{$client->name} is on {$plan->name}, which allows {$max} active ".str('board')->plural($max).'. Archive a board, or move to a bigger plan on the Plan page.';
    }

    /**
     * Why nobody else can be invited, for the Members page.
     */
    public function memberLimitMessage(Client $client): string
    {
        $plan = $this->planFor($client);
        $capacity = (int) $this->memberCapacity($client);

        return $plan->chargesPerMember()
            ? "{$client->name} pays for {$capacity} ".str('member')->plural($capacity).' on '.$plan->name.', counting pending invitations. Add members on the Plan page.'
            : "{$plan->name} is for one person. Move to Team on the Plan page to invite your team.";
    }

    /**
     * Read-only after the grace period of an unpaid subscription: everything stays visible, changes are refused.
     */
    public function isReadOnly(Client $client): bool
    {
        return $this->subscriptionFor($client)?->status === SubscriptionStatus::ReadOnly;
    }

    private function countLimit(Plan $plan, string $key): ?int
    {
        $limits = $plan->limits ?? [];

        if (! array_key_exists($key, $limits)) {
            return 0;
        }

        return $limits[$key] === null ? null : (int) $limits[$key];
    }
}

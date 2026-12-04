<?php

namespace App\Billing;

use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Models\Board;
use App\Models\Client;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * The only place that answers plan questions for a client (ADR-33). The plan comes from the client's live
 * subscription, or Free. A null limit means unlimited; a missing key means not included (never `?? 0` on a
 * nullable limit). Over a limit, nothing is removed: a client administrator chooses which boards and members to keep,
 * and the rest is read-only (ADR-34, which replaced ADR-33's "nothing is locked").
 */
class PlanLimits
{
    /**
     * Days before a client administrator can change what the client keeps (ADR-34).
     */
    public const NOMINATION_DAYS = 30;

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
     * Whether the plan includes a feature: file_uploads, outside_comments, calendar, team_calendar or api.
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

    /**
     * More active boards than the plan allows (ADR-34).
     */
    public function isOverBoardLimit(Client $client): bool
    {
        $max = $this->maxBoards($client);

        return $max !== null && $this->boardCount($client) > $max;
    }

    /**
     * More members than the plan allows (ADR-34). Open invitations don't count here: they can't be accepted while
     * there is no room (canAcceptInvitation).
     */
    public function isOverMemberLimit(Client $client): bool
    {
        $capacity = $this->memberCapacity($client);

        return $capacity !== null && $client->memberships()->count() > $capacity;
    }

    public function isOverLimits(Client $client): bool
    {
        return $this->isOverBoardLimit($client) || $this->isOverMemberLimit($client);
    }

    /**
     * Whether an over-limit client's administrators have chosen what to keep, within the limits (ADR-34). For each
     * limit the client is over: at least one and at most the allowed number of active boards kept, and at most the
     * allowed number of members kept, at least one of them a client administrator. Without it, every board and
     * member of an over-limit client is read-only.
     */
    public function hasValidNomination(Client $client): bool
    {
        return once(function () use ($client): bool {
            if ($client->plan_nominated_at === null) {
                return false;
            }

            if ($this->isOverBoardLimit($client)) {
                $kept = $this->keptBoardsQuery($client)->count();

                if ($kept < 1 || $kept > (int) $this->maxBoards($client)) {
                    return false;
                }
            }

            if ($this->isOverMemberLimit($client)) {
                $kept = $client->memberships()->whereNotNull('kept_at');

                if ((clone $kept)->count() > (int) $this->memberCapacity($client) || ! (clone $kept)->where('role', Role::Admin)->exists()) {
                    return false;
                }
            }

            return true;
        });
    }

    /**
     * Over the limits without a valid nomination: everything is read-only until a client administrator chooses.
     */
    public function needsNomination(Client $client): bool
    {
        return $this->isOverLimits($client) && ! $this->hasValidNomination($client);
    }

    /**
     * Whether changes can be made on the board under the plan (ADR-34): always within the limits; over them, only
     * on boards kept by a valid nomination. Archived boards follow their own rules (BoardPolicy::restore).
     */
    public function isBoardKept(Board $board): bool
    {
        $client = $board->client;

        if (! $this->isOverLimits($client)) {
            return true;
        }

        if (! $this->hasValidNomination($client)) {
            return false;
        }

        return ! $this->isOverBoardLimit($client) || $board->kept_at !== null;
    }

    /**
     * Whether the user can make changes in the client under the plan (ADR-34): always within the limits, and
     * platform administrators always (they aren't members, so they don't count). Over the limits, only members kept
     * by a valid nomination.
     */
    public function isMemberKept(Client $client, User $user): bool
    {
        if ($user->is_platform_admin && $user->roleIn($client) === null) {
            return true;
        }

        if (! $this->isOverLimits($client)) {
            return true;
        }

        if (! $this->hasValidNomination($client)) {
            return false;
        }

        return ! $this->isOverMemberLimit($client)
            || $client->memberships()->where('user_id', $user->getKey())->whereNotNull('kept_at')->exists();
    }

    /**
     * IDs of the client's members who can't be assigned cards, added to boards or made board administrators
     * (ADR-34). Empty within the limits.
     *
     * @return list<string>
     */
    public function unkeptMemberIds(Client $client): array
    {
        if (! $this->isOverLimits($client)) {
            return [];
        }

        $memberships = $client->memberships();

        if ($this->hasValidNomination($client)) {
            if (! $this->isOverMemberLimit($client)) {
                return [];
            }

            $memberships->whereNull('kept_at');
        }

        return $memberships->pluck('user_id')->all();
    }

    /**
     * Whether an archived board can be restored: not while it would put the client over its board limit.
     */
    public function canRestoreBoard(Client $client): bool
    {
        return $this->canCreateBoard($client);
    }

    /**
     * Whether someone new can join from an invitation: not while it would put the client over its member limit.
     */
    public function canAcceptInvitation(Client $client): bool
    {
        $capacity = $this->memberCapacity($client);

        return $capacity === null || $client->memberships()->count() < $capacity;
    }

    /**
     * When the client administrators may next change what they keep, or null when they may now (ADR-34): a valid
     * nomination can be changed once every NOMINATION_DAYS days; an invalid or missing one can always be made.
     */
    public function nextNominationAt(Client $client): ?CarbonInterface
    {
        if ($client->plan_nominated_at === null || ! $this->hasValidNomination($client)) {
            return null;
        }

        $next = $client->plan_nominated_at->copy()->addDays(self::NOMINATION_DAYS);

        return $next->isFuture() ? $next : null;
    }

    /**
     * Why changes are refused for an over-limit client, for the banner and refused requests.
     */
    public function nominationMessage(Client $client): string
    {
        $plan = $this->planFor($client);
        $parts = [];

        if (($max = $this->maxBoards($client)) !== null) {
            $parts[] = $max.' '.str('board')->plural($max);
        }

        if (($capacity = $this->memberCapacity($client)) !== null) {
            $parts[] = $capacity.' '.str('member')->plural($capacity);
        }

        return "{$client->name} is on {$plan->name}, which allows ".implode(' and ', $parts).'.';
    }

    /**
     * @return Builder<Board>
     */
    public function keptBoardsQuery(Client $client): Builder
    {
        return Board::query()->withoutGlobalScopes()
            ->where('client_id', $client->getKey())
            ->whereNull('archived_at')
            ->whereNotNull('kept_at');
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

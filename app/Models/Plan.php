<?php

namespace App\Models;

use App\Enums\BillingPeriod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A plan with its prices and limits (ADR-33). Limits live in the limits column, so platform administrators change
 * them on the Plans page. Only App\Billing\PlanLimits reads them for a client.
 */
#[Fillable(['name', 'price_monthly_cents', 'price_yearly_cents', 'price_per_member_monthly_cents', 'price_per_member_yearly_cents', 'included_members', 'prices_include_vat', 'limits', 'is_active'])]
class Plan extends Model
{
    use HasUuids;

    public const FREE = 'free';

    public const STANDARD = 'standard';

    public const PRO = 'pro';

    public const TEAM = 'team';

    /**
     * The limit keys and their kinds, in the order the Plans page shows them.
     *
     * @var array<string, string>
     */
    public const LIMITS = [
        'max_boards' => 'count',
        'max_members' => 'count',
        'file_uploads' => 'feature',
        'outside_comments' => 'feature',
        'calendar' => 'feature',
        'team_calendar' => 'feature',
        'reports' => 'reports',
        'api' => 'feature',
    ];

    /**
     * Report levels, from least to most (ADR-33).
     *
     * @var list<string>
     */
    public const REPORT_LEVELS = ['basic', 'advanced', 'custom'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_monthly_cents' => 'integer',
            'price_yearly_cents' => 'integer',
            'price_per_member_monthly_cents' => 'integer',
            'price_per_member_yearly_cents' => 'integer',
            'included_members' => 'integer',
            'prices_include_vat' => 'boolean',
            'limits' => 'array',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order');
    }

    public function isFree(): bool
    {
        return $this->code === self::FREE;
    }

    /**
     * Whether the plan is bought per member, with some included in the base price (Team): its member limit is
     * unlimited, so the members paid for set the limit instead.
     */
    public function chargesPerMember(): bool
    {
        $limits = $this->limits ?? [];

        return array_key_exists('max_members', $limits) && $limits['max_members'] === null;
    }

    /**
     * The price for a period and number of members: the base price plus each member beyond those included.
     */
    public function priceCents(BillingPeriod $period, int $members = 1): int
    {
        $base = $period === BillingPeriod::Monthly ? $this->price_monthly_cents : $this->price_yearly_cents;
        $perMember = $period === BillingPeriod::Monthly ? $this->price_per_member_monthly_cents : $this->price_per_member_yearly_cents;
        $extra = $this->chargesPerMember() ? max(0, $members - $this->included_members) : 0;

        return $base + $extra * $perMember;
    }

    /**
     * Whether a client can check out on this plan for the period: an active paid plan with a price set.
     */
    public function isPurchasable(BillingPeriod $period): bool
    {
        return $this->is_active && ! $this->isFree() && $this->priceCents($period, $this->included_members) > 0;
    }

    /**
     * The plan's limits in words, for the plan cards on the landing page and the Plan page. A null limit means
     * unlimited; never `?? 0` on it (i2wS KN-27).
     *
     * @return list<string>
     */
    public function featureList(): array
    {
        $limits = $this->limits ?? [];
        $maxBoards = array_key_exists('max_boards', $limits) ? $limits['max_boards'] : 0;
        $reportLabels = ['basic' => 'Basic reports', 'advanced' => 'Advanced reports', 'custom' => 'Advanced and custom reports'];

        return array_values(array_filter([
            $maxBoards === null ? 'Unlimited boards' : $maxBoards.' '.Str::plural('board', $maxBoards),
            $this->chargesPerMember() ? "Team members, {$this->included_members} included" : 'For one person',
            ($limits['file_uploads'] ?? false) ? 'File uploads' : 'No file uploads',
            ($limits['outside_comments'] ?? false) ? 'Comments from people outside your team' : null,
            ($limits['team_calendar'] ?? false) ? 'Member and team calendar' : (($limits['calendar'] ?? false) ? 'Calendar' : null),
            $reportLabels[$limits['reports'] ?? ''] ?? null,
            ($limits['api'] ?? false) ? 'API for DevOps integrations' : null,
            'Support',
        ]));
    }

    public static function free(): self
    {
        return self::query()->where('code', self::FREE)->firstOrFail();
    }

    public static function formatCents(int $cents, string $currency = 'ZAR'): string
    {
        return ($currency === 'ZAR' ? 'R' : $currency.' ').number_format($cents / 100, 2, '.', ' ');
    }
}

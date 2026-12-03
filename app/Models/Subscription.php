<?php

namespace App\Models;

use App\Enums\BillingPeriod;
use App\Enums\SubscriptionStatus;
use App\Models\Concerns\BelongsToClient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A client's paid plan (ADR-33), paid through PayFast or set by hand by a platform administrator ("manual"). Changed
 * only through App\Billing\Subscriptions.
 */
class Subscription extends Model
{
    use BelongsToClient, HasUuids;

    public const PROVIDER_PAYFAST = 'payfast';

    public const PROVIDER_MANUAL = 'manual';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'billing_period' => BillingPeriod::class,
            'status' => SubscriptionStatus::class,
            'members' => 'integer',
            'amount_cents' => 'integer',
            'current_period_ends_at' => 'datetime',
            'grace_ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->whereIn('status', SubscriptionStatus::live());
    }

    public function isLive(): bool
    {
        return in_array($this->status, SubscriptionStatus::live(), true);
    }

    public function isPayFast(): bool
    {
        return $this->provider === self::PROVIDER_PAYFAST;
    }

    /**
     * Cancelled by the client: it runs to the end of the period already paid, then the client is on Free.
     */
    public function isEnding(): bool
    {
        return $this->cancelled_at !== null && $this->isLive();
    }
}

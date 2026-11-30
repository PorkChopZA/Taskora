<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Role;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'timezone'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, Notifiable;

    /**
     * Defaults that match the database, so new instances answer correctly before they are reloaded.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_platform_admin' => false,
        'timezone' => self::DEFAULT_TIMEZONE,
    ];

    /**
     * Time zone for new users until they choose their own (ADR-10, plan Q9).
     */
    public const DEFAULT_TIMEZONE = 'Africa/Johannesburg';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    /**
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /**
     * Cards the user is assigned to, in every client (ADR-11). Scope by client before showing them.
     *
     * @return BelongsToMany<Card, $this, CardAssignee>
     */
    public function assignedCards(): BelongsToMany
    {
        return $this->belongsToMany(Card::class, 'card_assignees')
            ->using(CardAssignee::class)
            ->withPivot('client_id')
            ->withTimestamps();
    }

    /**
     * Cards the user follows, in every client (ADR-26). Scope by client before showing them.
     *
     * @return BelongsToMany<Card, $this, CardFollower>
     */
    public function followedCards(): BelongsToMany
    {
        return $this->belongsToMany(Card::class, 'card_followers')
            ->using(CardFollower::class)
            ->withPivot('client_id')
            ->withTimestamps();
    }

    /**
     * A moment in time, shown in this user's time zone (ADR-10). Stored times stay UTC.
     */
    public function localTime(CarbonInterface $time): CarbonImmutable
    {
        return CarbonImmutable::instance($time)->setTimezone($this->timezone);
    }

    /**
     * Today's date where this user is. "Overdue" and "due this week" use it (ADR-10).
     */
    public function localToday(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone)->startOfDay();
    }

    /**
     * The user's role in the client, or null when they are not a member. Remembered for the rest of the
     * request, since the sidebar and gates ask more than once.
     */
    public function roleIn(Client $client): ?Role
    {
        return once(function () use ($client): ?Role {
            return $this->memberships()->whereBelongsTo($client)->first(['role'])?->role;
        });
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_platform_admin' => 'boolean',
        ];
    }
}

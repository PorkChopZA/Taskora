<?php

namespace App\Models;

use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * A tenant (ADR-5): a company or team using i2wT. Platform administrators create and suspend clients.
 */
#[Fillable(['name', 'slug'])]
class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * Slugs that can't be used, because tenant URLs start with the slug (`/{client}/boards`) and would
     * clash with the app's own top-level paths.
     *
     * @var list<string>
     */
    public const RESERVED_SLUGS = [
        'account', 'admin', 'api', 'assets', 'build', 'dashboard', 'forgot-password', 'invitations', 'login',
        'logout', 'password', 'payfast', 'register', 'request', 'reset-password', 'settings', 'storage', 'support', 'two-factor-challenge',
        'up', 'vendor',
    ];

    /**
     * Container key for the client whose page is being handled (set by SetCurrentClient).
     */
    public const CURRENT = 'i2wt.current-client';

    /**
     * Defaults that match the database, so new instances answer correctly before they are reloaded (KN-5).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'requires_two_factor' => false,
    ];

    /**
     * The client whose page is being handled, or null outside client pages (admin pages, console, jobs).
     */
    public static function current(): ?self
    {
        return app()->bound(self::CURRENT) ? app(self::CURRENT) : null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'suspended_at' => 'datetime',
            'plan_nominated_at' => 'datetime',
            'requires_two_factor' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /**
     * @return HasMany<Board, $this>
     */
    public function boards(): HasMany
    {
        return $this->hasMany(Board::class);
    }

    /**
     * @return HasMany<Card, $this>
     */
    public function cards(): HasMany
    {
        return $this->hasMany(Card::class);
    }

    /**
     * Every subscription the client has had, including pending checkouts (ADR-33).
     *
     * @return HasMany<Subscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Support tickets from this client's people (ADR-31).
     *
     * @return HasMany<SupportTicket, $this>
     */
    public function supportTickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class);
    }

    /**
     * Checklist templates shared by all of this client's boards (ADR-19), by name.
     *
     * @return HasMany<ChecklistTemplate, $this>
     */
    public function checklistTemplates(): HasMany
    {
        return $this->hasMany(ChecklistTemplate::class)->orderBy('name');
    }

    /**
     * @return HasMany<Invitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }

    /**
     * A free slug for a new client called $name (ADR-35): the name as a slug, with -2, -3… added when it is taken
     * or reserved. Too short or all-digit slugs get "team-" in front, as ClientRequest would refuse them.
     */
    public static function availableSlugFor(string $name): string
    {
        $base = Str::of(Str::slug($name))->limit(36, '')->rtrim('-')->toString();

        if (strlen($base) < 3 || ctype_digit($base)) {
            $base = rtrim('team-'.$base, '-');
        }

        $slug = $base;

        for ($number = 2; self::slugIsTaken($slug); $number++) {
            $slug = "{$base}-{$number}";
        }

        return $slug;
    }

    private static function slugIsTaken(string $slug): bool
    {
        return in_array($slug, self::RESERVED_SLUGS, true)
            || self::withTrashed()->where('slug', $slug)->exists();
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }
}

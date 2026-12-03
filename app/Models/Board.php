<?php

namespace App\Models;

use App\Enums\BoardIcon;
use App\Enums\LabelColour;
use App\Enums\Role;
use App\Models\Concerns\BelongsToClient;
use Database\Factories\BoardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * A Kanban board inside one client (ADR-7). Archived boards are hidden from the main list and can be
 * restored. Each board has an icon and a colour (null means the brand colour), and may have a Done swimlane whose
 * cards are left out of the Overview, My tasks and the Calendar (ADR-29). Members see only the boards they have been
 * given access to; client administrators see them all (ADR-30).
 */
#[Fillable(['name', 'description', 'icon', 'colour', 'done_swimlane_id'])]
class Board extends Model
{
    /** @use HasFactory<BoardFactory> */
    use BelongsToClient, HasFactory, HasUuids;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'icon' => 'folder',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'archived_at' => 'datetime',
            'kept_at' => 'datetime',
            'icon' => BoardIcon::class,
            'colour' => LabelColour::class,
        ];
    }

    /**
     * Classes for the tinted square behind the board's icon.
     */
    public function iconTileClasses(): string
    {
        return $this->colour?->chipClasses() ?? 'bg-primary/10 text-primary';
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Members who administer this board (ADR-17). Client administrators administer every board without
     * being listed here.
     *
     * @return BelongsToMany<User, $this, BoardAdmin>
     */
    public function admins(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'board_admins')
            ->using(BoardAdmin::class)
            ->withPivot('client_id')
            ->withTimestamps()
            ->orderBy('users.name');
    }

    /**
     * Whether the user is listed as one of this board's administrators.
     */
    public function isListedAdmin(User $user): bool
    {
        return once(fn (): bool => $this->admins()->whereKey($user->getKey())->exists());
    }

    /**
     * Members who may see and work on this board (ADR-30). Client administrators see every board without being
     * listed here.
     *
     * @return BelongsToMany<User, $this, BoardMember>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'board_members')
            ->using(BoardMember::class)
            ->withPivot('client_id')
            ->withTimestamps()
            ->orderBy('users.name');
    }

    /**
     * Whether the user is listed as having access to this board.
     */
    public function hasMember(User $user): bool
    {
        return once(fn (): bool => $this->members()->whereKey($user->getKey())->exists());
    }

    /**
     * Give a member of the board's client access to it. Does nothing when they already have it.
     */
    public function addMember(User $user): void
    {
        $this->members()->syncWithoutDetaching([$user->getKey() => ['client_id' => $this->client_id]]);
    }

    /**
     * Take a member's access away (ADR-30). If they can no longer see the board (they aren't a client or
     * platform administrator), they are also unassigned from its cards, unfollow them and stop administering it,
     * as leaving the client does for every board (Membership::booted).
     */
    public function removeMember(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $this->members()->detach($user->getKey());

            if ($user->is_platform_admin || $user->roleIn($this->client) === Role::Admin) {
                return;
            }

            $cardIds = Card::query()->withoutGlobalScopes()->where('board_id', $this->getKey())->select('id');

            CardAssignee::query()->withoutGlobalScopes()->where('user_id', $user->getKey())->whereIn('card_id', $cardIds)->delete();
            CardFollower::query()->withoutGlobalScopes()->where('user_id', $user->getKey())->whereIn('card_id', $cardIds)->delete();
            $this->admins()->detach($user->getKey());
        });
    }

    /**
     * The client's members who can see this board, by name: its client administrators and the members listed on
     * it. Cards can only be assigned to, and followed by, these people.
     *
     * @return Collection<int, User>
     */
    public function people(): Collection
    {
        return User::query()
            ->whereIn('id', fn (QueryBuilder $query) => $query->select('user_id')
                ->from('memberships')
                ->where('client_id', $this->client_id)
                ->where(fn (QueryBuilder $access) => $access->where('role', Role::Admin->value)
                    ->orWhereIn('user_id', fn (QueryBuilder $members) => $members->select('user_id')
                        ->from('board_members')
                        ->where('board_id', $this->getKey()))))
            ->get()
            ->sortBy(fn (User $user): string => mb_strtolower($user->name))
            ->values();
    }

    /**
     * Whether the user is one of the people who can see this board, for checks on someone other than the
     * signed-in user (assigning, following).
     */
    public function isVisibleTo(User $user): bool
    {
        return $user->is_platform_admin
            || $user->roleIn($this->client) === Role::Admin
            || ($user->roleIn($this->client) !== null && $this->hasMember($user));
    }

    /**
     * The swimlane whose cards count as finished (ADR-29). Null when the board has none.
     *
     * @return BelongsTo<Swimlane, $this>
     */
    public function doneSwimlane(): BelongsTo
    {
        return $this->belongsTo(Swimlane::class, 'done_swimlane_id');
    }

    /**
     * @return HasMany<Swimlane, $this>
     */
    public function swimlanes(): HasMany
    {
        return $this->hasMany(Swimlane::class);
    }

    /**
     * @return HasMany<Label, $this>
     */
    public function labels(): HasMany
    {
        return $this->hasMany(Label::class)->orderBy('name');
    }

    /**
     * @return HasMany<Card, $this>
     */
    public function cards(): HasMany
    {
        return $this->hasMany(Card::class);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * Boards the user can see (ADR-30): every board for a platform administrator, every board of the clients they
     * administer, and otherwise only the boards they are listed on. The same rule as isVisibleTo, in SQL.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->is_platform_admin) {
            return;
        }

        $query->where(fn (Builder $access) => $access
            ->whereExists(fn (QueryBuilder $admin) => $admin->select(DB::raw(1))
                ->from('memberships')
                ->whereColumn('memberships.client_id', $query->qualifyColumn('client_id'))
                ->where('memberships.user_id', $user->getKey())
                ->where('memberships.role', Role::Admin->value))
            ->orWhereExists(fn (QueryBuilder $member) => $member->select(DB::raw(1))
                ->from('board_members')
                ->whereColumn('board_members.board_id', $query->qualifyColumn('id'))
                ->where('board_members.user_id', $user->getKey())));
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeArchived(Builder $query): void
    {
        $query->whereNotNull('archived_at');
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClient;
use Database\Factories\BoardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A Kanban board inside one client (ADR-7). Archived boards are hidden from the main list and can be
 * restored.
 */
#[Fillable(['name', 'description'])]
class Board extends Model
{
    /** @use HasFactory<BoardFactory> */
    use BelongsToClient, HasFactory, HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'archived_at' => 'datetime',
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
     * @param  Builder<self>  $query
     */
    public function scopeArchived(Builder $query): void
    {
        $query->whereNotNull('archived_at');
    }
}

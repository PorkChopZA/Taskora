<?php

namespace App\Models;

use App\Enums\BoardIcon;
use App\Enums\LabelColour;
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
 * restored. Each board has an icon and a colour (null means the brand colour), and may have a Done swimlane whose
 * cards are left out of the Overview, My tasks and the Calendar (ADR-29).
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
     * @param  Builder<self>  $query
     */
    public function scopeArchived(Builder $query): void
    {
        $query->whereNotNull('archived_at');
    }
}

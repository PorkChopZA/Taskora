<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClient;
use Database\Factories\ChecklistTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A checklist template, shared by every board of its client (ADR-19). Applying it copies its items onto a
 * card's checklist.
 */
#[Fillable(['name'])]
class ChecklistTemplate extends Model
{
    /** @use HasFactory<ChecklistTemplateFactory> */
    use BelongsToClient, HasFactory, HasUuids;

    public const NAME_MAX_LENGTH = 80;

    public const MAX_ITEMS = 50;

    /**
     * @return HasMany<ChecklistTemplateItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ChecklistTemplateItem::class)->orderBy('position');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Replace the template's items with these lines, in order, at gapped positions (ADR-7).
     *
     * @param  list<string>  $bodies
     */
    public function replaceItems(array $bodies): void
    {
        $this->items()->delete();

        foreach (array_values($bodies) as $index => $body) {
            (new ChecklistTemplateItem(['body' => $body]))->forceFill([
                'client_id' => $this->client_id,
                'checklist_template_id' => $this->getKey(),
                'position' => ($index + 1) * ChecklistItem::POSITION_GAP,
            ])->save();
        }
    }
}

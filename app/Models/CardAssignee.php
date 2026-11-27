<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClient;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * One person assigned to one card (ADR-11). Only members of the card's client can be assigned; removing a
 * membership removes that person's assignments in the client (see Membership::booted).
 */
class CardAssignee extends Pivot
{
    use BelongsToClient;

    protected $table = 'card_assignees';
}

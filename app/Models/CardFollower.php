<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClient;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * One person following one card (ADR-26). Only members of the card's client can follow; removing a
 * membership removes that person's follows in the client (see Membership::booted).
 */
class CardFollower extends Pivot
{
    use BelongsToClient;

    protected $table = 'card_followers';
}

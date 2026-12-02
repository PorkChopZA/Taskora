<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClient;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A member who may see and work on one board (ADR-30). Client administrators see every board without
 * being listed here.
 */
class BoardMember extends Pivot
{
    use BelongsToClient;

    protected $table = 'board_members';
}

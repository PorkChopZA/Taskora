<?php

namespace Tests\Feature;

use App\Models\Board;
use App\Models\Membership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The board_members migration (ADR-30): existing members start with no access, except to the boards they
 * administer.
 */
class BoardMembersMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_board_administrators_get_access_to_their_own_boards(): void
    {
        $boardAdmin = Membership::factory()->create();
        $member = Membership::factory()->for($boardAdmin->client)->create();
        $administered = Board::factory()->for($boardAdmin->client)->create();
        $other = Board::factory()->for($boardAdmin->client)->create();
        $administered->admins()->attach($boardAdmin->user_id, ['client_id' => $boardAdmin->client_id]);

        $migration = require database_path('migrations/2026_12_02_201520_create_board_members_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('board_members'));
        $migration->up();

        $row = DB::table('board_members')->sole();
        $this->assertSame([$boardAdmin->client_id, $administered->id, $boardAdmin->user_id], [$row->client_id, $row->board_id, $row->user_id]);
        $this->assertNotNull($row->created_at);
        $this->assertSame(0, DB::table('board_members')->where('user_id', $member->user_id)->orWhere('board_id', $other->id)->count());
    }
}

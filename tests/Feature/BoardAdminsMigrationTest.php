<?php

namespace Tests\Feature;

use App\Models\Board;
use App\Models\Membership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The board_admins migration makes each board's creator one of its administrators (ADR-17).
 */
class BoardAdminsMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_creators_who_are_still_members_become_board_administrators(): void
    {
        $member = Membership::factory()->create();
        $kept = Board::factory()->for($member->client)->for($member->user, 'creator')->create();
        $leftClient = Board::factory()->create();
        $noCreator = Board::factory()->create(['created_by' => null]);

        $migration = require database_path('migrations/2026_11_28_143007_create_board_admins_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('board_admins'));
        $migration->up();

        $rows = DB::table('board_admins')->get();
        $this->assertCount(1, $rows);
        $this->assertSame([$member->client_id, $kept->id, $member->user_id], [$rows[0]->client_id, $rows[0]->board_id, $rows[0]->user_id]);
        $this->assertNotNull($rows[0]->created_at);
        $this->assertNotContains($leftClient->id, $rows->pluck('board_id'));
        $this->assertNotContains($noCreator->id, $rows->pluck('board_id'));
    }
}

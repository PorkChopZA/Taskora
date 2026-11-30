<?php

namespace Tests\Feature;

use App\Models\Board;
use App\Models\Swimlane;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The migration that adds each board's Done swimlane picks an existing board's one active "Done" swimlane (ADR-29).
 */
class BoardDoneSwimlaneMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_11_30_192021_add_done_swimlane_id_to_boards_table.php');
    }

    public function test_the_column_is_added_and_removed(): void
    {
        $migration = $this->migration();

        $migration->down();
        $this->assertFalse(Schema::hasColumn('boards', 'done_swimlane_id'));
        $migration->up();
        $this->assertTrue(Schema::hasColumn('boards', 'done_swimlane_id'));
    }

    /**
     * The backfill is tested on its own: inside the test's transaction, SQLite can't turn foreign keys off while it
     * rebuilds the boards table, so running up() over existing boards would cascade-delete their swimlanes. MySQL
     * adds the column in place.
     */
    public function test_existing_boards_get_their_one_active_done_swimlane(): void
    {
        $withDone = Board::factory()->create();
        Swimlane::factory()->for($withDone)->create(['name' => 'To do']);
        $done = Swimlane::factory()->for($withDone)->create(['name' => 'Done']);
        $archivedDone = Board::factory()->create();
        Swimlane::factory()->for($archivedDone)->create(['name' => 'Done', 'archived_at' => now()]);
        $twoDone = Board::factory()->create();
        Swimlane::factory()->count(2)->for($twoDone)->create(['name' => 'Done']);
        $noDone = Board::factory()->create();
        Swimlane::factory()->for($noDone)->create(['name' => 'Shipped']);
        $alreadyChosen = Board::factory()->create();
        $shipped = Swimlane::factory()->for($alreadyChosen)->create(['name' => 'Shipped']);
        Swimlane::factory()->for($alreadyChosen)->create(['name' => 'Done']);
        $alreadyChosen->forceFill(['done_swimlane_id' => $shipped->id])->save();

        $this->migration()->backfill();

        $this->assertSame($done->id, $withDone->fresh()->done_swimlane_id);
        $this->assertNull($archivedDone->fresh()->done_swimlane_id);
        $this->assertNull($twoDone->fresh()->done_swimlane_id);
        $this->assertNull($noDone->fresh()->done_swimlane_id);
        $this->assertSame($shipped->id, $alreadyChosen->fresh()->done_swimlane_id);
    }
}

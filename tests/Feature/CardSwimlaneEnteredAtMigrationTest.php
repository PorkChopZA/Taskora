<?php

namespace Tests\Feature;

use App\Enums\ActivityType;
use App\Models\Card;
use App\Models\Swimlane;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The migration that records when each card entered its swimlane fills it in for existing cards (ADR-32).
 */
class CardSwimlaneEnteredAtMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_12_03_064922_add_swimlane_entered_at_to_cards_table.php');
    }

    public function test_the_column_is_added_and_removed(): void
    {
        $migration = $this->migration();

        $migration->down();
        $this->assertFalse(Schema::hasColumn('cards', 'swimlane_entered_at'));
        $migration->up();
        $this->assertTrue(Schema::hasColumn('cards', 'swimlane_entered_at'));
    }

    public function test_existing_cards_get_their_latest_move_or_their_created_time(): void
    {
        $swimlane = Swimlane::factory()->create(['name' => 'Shipped']);
        $moved = Card::factory()->for($swimlane)->create(['created_at' => '2026-11-01 08:00:00']);
        $neverMoved = Card::factory()->for($swimlane)->create(['created_at' => '2026-11-02 08:00:00']);
        DB::table('cards')->update(['swimlane_entered_at' => null]);

        $this->travelTo('2026-11-03 09:00:00');
        $moved->recordActivity(ActivityType::Moved, null, ['from' => 'To do', 'to' => 'Doing']);
        // The swimlane was renamed after this move; the latest move still counts.
        $this->travelTo('2026-11-05 11:00:00');
        $moved->recordActivity(ActivityType::Moved, null, ['from' => 'Doing', 'to' => 'Done']);
        $this->travelTo('2026-11-06 11:00:00');
        $moved->recordActivity(ActivityType::Renamed, null, ['from' => 'Old title']);

        $this->migration()->backfill();

        $this->assertSame('2026-11-05 11:00:00', $moved->fresh()->swimlane_entered_at->toDateTimeString());
        $this->assertSame('2026-11-02 08:00:00', $neverMoved->fresh()->swimlane_entered_at->toDateTimeString());
    }
}

<?php

namespace Tests\Feature;

use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The migration that adds followers makes each existing card's creator follow it (ADR-26).
 */
class CardFollowersMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_cards_are_followed_by_creators_who_are_still_members(): void
    {
        $client = Client::factory()->create();
        $swimlane = Swimlane::factory()->for(Board::factory()->for($client))->create();
        $member = Membership::factory()->for($client)->create()->user;
        $formerMember = User::factory()->create();
        $memberCard = Card::factory()->for($swimlane)->create(['created_by' => $member->id]);
        Card::factory()->for($swimlane)->create(['created_by' => $formerMember->id]);

        $migration = require database_path('migrations/2026_11_30_102500_create_card_followers_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('card_followers'));
        $this->assertFalse(Schema::hasColumn('cards', 'follower_digest_since'));
        $migration->up();

        $this->assertSame(
            [[$client->id, $memberCard->id, $member->id]],
            DB::table('card_followers')->get()->map(fn ($row): array => [$row->client_id, $row->card_id, $row->user_id])->all(),
        );
    }
}

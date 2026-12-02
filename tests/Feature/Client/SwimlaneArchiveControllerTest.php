<?php

namespace Tests\Feature\Client;

use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SwimlaneArchiveControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private User $boardAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->create();
        $this->board = Board::factory()->for($this->client)->create();
        $this->boardAdmin = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;
        $this->board->admins()->attach($this->boardAdmin, ['client_id' => $this->client->id]);
    }

    public function test_a_board_administrator_archives_a_swimlane_and_its_cards_disappear_from_the_board(): void
    {
        $swimlane = Swimlane::factory()->for($this->board)->create(['name' => 'Ideas']);
        Card::factory()->for($swimlane)->create(['title' => 'Hidden with its swimlane']);

        $this->actingAs($this->boardAdmin)
            ->post(route('client.boards.swimlanes.archive', [$this->client, $this->board, $swimlane]))
            ->assertSessionHas('status', 'Archived Ideas. Restore it from Archived swimlanes below the board.');

        $this->assertTrue($swimlane->fresh()->isArchived());
        $this->actingAs($this->boardAdmin)->get(route('client.boards.show', [$this->client, $this->board]))
            ->assertSeeInOrder(['Archived swimlanes', 'Ideas'])
            ->assertDontSee('Hidden with its swimlane');
    }

    public function test_a_restored_swimlane_comes_back_at_the_end_with_its_cards(): void
    {
        Swimlane::factory()->for($this->board)->create(['position' => 1024]);
        Swimlane::factory()->for($this->board)->create(['position' => 2048]);
        $swimlane = Swimlane::factory()->for($this->board)->archived()->create(['name' => 'Ideas', 'position' => 512]);
        Card::factory()->for($swimlane)->create(['title' => 'Back again']);

        $this->actingAs($this->boardAdmin)
            ->delete(route('client.boards.swimlanes.restore', [$this->client, $this->board, $swimlane]))
            ->assertSessionHas('status', 'Restored Ideas.');

        $swimlane->refresh();
        $this->assertFalse($swimlane->isArchived());
        $this->assertSame(3072, $swimlane->position);
        $this->actingAs($this->boardAdmin)->get(route('client.boards.show', [$this->client, $this->board]))->assertSee('Back again');
    }

    public function test_an_archived_board_is_read_only(): void
    {
        $swimlane = Swimlane::factory()->for($this->board)->create();
        $this->board->forceFill(['archived_at' => now()])->save();

        $this->actingAs($this->boardAdmin)->post(route('client.boards.swimlanes.archive', [$this->client, $this->board, $swimlane]))->assertForbidden();

        $this->assertFalse($swimlane->fresh()->isArchived());
    }
}

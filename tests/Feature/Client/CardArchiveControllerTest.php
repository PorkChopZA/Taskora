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

class CardArchiveControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private Swimlane $todo;

    private User $boardAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->create();
        $this->board = Board::factory()->for($this->client)->create();
        $this->todo = Swimlane::factory()->for($this->board)->create(['position' => 1024]);
        $this->boardAdmin = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;
        $this->board->admins()->attach($this->boardAdmin, ['client_id' => $this->client->id]);
    }

    public function test_a_board_administrator_archives_a_card(): void
    {
        $card = Card::factory()->for($this->todo)->create(['title' => 'Old idea']);

        $this->actingAs($this->boardAdmin)
            ->post(route('client.boards.cards.archive', [$this->client, $this->board, $card]))
            ->assertRedirect(route('client.boards.show', [$this->client, $this->board]))
            ->assertSessionHas('status', 'Archived Old idea. Find it under Archived cards at the top of the board.');

        $this->assertTrue($card->fresh()->isArchived());
    }

    public function test_a_restored_card_goes_to_the_bottom_of_its_swimlane(): void
    {
        Card::factory()->for($this->todo)->create(['position' => 5120]);
        $card = Card::factory()->for($this->todo)->archived()->create(['title' => 'Old idea', 'position' => 1024]);

        $this->actingAs($this->boardAdmin)
            ->delete(route('client.boards.cards.restore', [$this->client, $this->board, $card]))
            ->assertRedirect(route('client.boards.cards.show', [$this->client, $this->board, $card]))
            ->assertSessionHas('status', 'Restored Old idea.');

        $card->refresh();
        $this->assertFalse($card->isArchived());
        $this->assertSame(6144, $card->position);
    }

    public function test_an_archived_card_opens_with_a_restore_button(): void
    {
        $card = Card::factory()->for($this->todo)->archived()->create();

        $this->actingAs($this->boardAdmin)->get(route('client.boards.cards.show', [$this->client, $this->board, $card]))
            ->assertSee('This card is archived.')
            ->assertSee('Restore card')
            ->assertDontSee('Save card');
    }

    public function test_an_archived_board_is_read_only(): void
    {
        $card = Card::factory()->for($this->todo)->create();
        $this->board->forceFill(['archived_at' => now()])->save();

        $this->actingAs($this->boardAdmin)->post(route('client.boards.cards.archive', [$this->client, $this->board, $card]))->assertForbidden();

        $this->assertFalse($card->fresh()->isArchived());
    }
}

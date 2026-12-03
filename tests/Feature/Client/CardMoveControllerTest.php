<?php

namespace Tests\Feature\Client;

use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CardMoveControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private Swimlane $todo;

    private Swimlane $done;

    private User $member;

    /** @var array<string, Card> */
    private array $cards;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->onPlan('team')->create();
        $this->board = Board::factory()->for($this->client)->create();
        $this->todo = Swimlane::factory()->for($this->board)->create(['name' => 'To do', 'position' => 1024]);
        $this->done = Swimlane::factory()->for($this->board)->create(['name' => 'Done', 'position' => 2048]);
        $this->member = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;

        foreach (['A' => 1024, 'B' => 2048, 'C' => 3072] as $title => $position) {
            $this->cards[$title] = Card::factory()->for($this->todo)->create(['title' => $title, 'position' => $position]);
        }
        $this->cards['X'] = Card::factory()->for($this->done)->create(['title' => 'X', 'position' => 1024]);
    }

    /**
     * @return list<string>
     */
    private function titlesIn(Swimlane $swimlane): array
    {
        return $swimlane->cards()->active()->orderBy('position')->pluck('title')->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function move(Card $card, array $data): TestResponse
    {
        return $this->actingAs($this->member)->patch(route('client.boards.cards.move', [$this->client, $this->board, $card]), $data);
    }

    public function test_move_within_a_swimlane_between_two_cards(): void
    {
        $this->move($this->cards['C'], ['swimlane_id' => $this->todo->id, 'previous_card_id' => $this->cards['A']->id, 'next_card_id' => $this->cards['B']->id])
            ->assertRedirect(route('client.boards.cards.show', [$this->client, $this->board, $this->cards['C']]))
            ->assertSessionHas('status', 'Moved C to To do.');

        $this->assertSame(['A', 'C', 'B'], $this->titlesIn($this->todo));
        $this->assertSame(1536, $this->cards['C']->fresh()->position);
    }

    public function test_only_a_move_to_another_swimlane_records_when_the_card_entered_it(): void
    {
        $created = $this->cards['A']->swimlane_entered_at;
        $this->assertNotNull($created);
        $this->travel(2)->hours();

        $this->move($this->cards['A'], ['swimlane_id' => $this->todo->id, 'position' => 'bottom']);
        $this->assertEquals($created, $this->cards['A']->fresh()->swimlane_entered_at);

        $this->move($this->cards['A'], ['swimlane_id' => $this->done->id, 'position' => 'top']);
        $this->assertEquals(now()->startOfSecond(), $this->cards['A']->fresh()->swimlane_entered_at);
    }

    public function test_move_to_another_swimlane_at_the_top(): void
    {
        $this->move($this->cards['B'], ['swimlane_id' => $this->done->id, 'position' => 'top']);

        $this->assertSame(['A', 'C'], $this->titlesIn($this->todo));
        $this->assertSame(['B', 'X'], $this->titlesIn($this->done));
        $this->assertSame($this->done->id, $this->cards['B']->fresh()->swimlane_id);
    }

    public function test_move_to_another_swimlane_at_the_bottom(): void
    {
        $this->move($this->cards['A'], ['swimlane_id' => $this->done->id, 'position' => 'bottom']);

        $this->assertSame(['X', 'A'], $this->titlesIn($this->done));
        $this->assertSame(2048, $this->cards['A']->fresh()->position);
    }

    public function test_move_into_an_empty_swimlane(): void
    {
        $empty = Swimlane::factory()->for($this->board)->create(['position' => 3072]);

        $this->move($this->cards['A'], ['swimlane_id' => $empty->id]);

        $this->assertSame(['A'], $this->titlesIn($empty));
        $this->assertSame(1024, $this->cards['A']->fresh()->position);
    }

    public function test_the_swimlane_is_renumbered_when_there_is_no_gap_left(): void
    {
        $this->cards['B']->forceFill(['position' => 1025])->save();

        $this->move($this->cards['C'], ['swimlane_id' => $this->todo->id, 'previous_card_id' => $this->cards['A']->id, 'next_card_id' => $this->cards['B']->id]);

        $this->assertSame(['A', 'C', 'B'], $this->titlesIn($this->todo));
        $this->assertSame([1024, 1536, 2048], $this->todo->cards()->orderBy('position')->pluck('position')->all());
    }

    public function test_drag_and_drop_requests_get_json(): void
    {
        $this->actingAs($this->member)
            ->patchJson(route('client.boards.cards.move', [$this->client, $this->board, $this->cards['A']]), [
                'swimlane_id' => $this->done->id,
                'previous_card_id' => $this->cards['X']->id,
            ])
            ->assertOk()
            ->assertExactJson(['id' => $this->cards['A']->id, 'swimlane_id' => $this->done->id, 'position' => 2048, 'status' => 'Moved A to Done.']);
    }

    public function test_a_card_cannot_move_to_a_swimlane_on_another_board(): void
    {
        $elsewhere = Swimlane::factory()->for(Board::factory()->for($this->client))->create();

        $this->move($this->cards['A'], ['swimlane_id' => $elsewhere->id, 'position' => 'top'])
            ->assertSessionHasErrors(['swimlane_id' => 'Cards can only move to an active swimlane on the same board.']);

        $this->assertSame($this->todo->id, $this->cards['A']->fresh()->swimlane_id);
    }

    public function test_a_card_cannot_move_to_a_swimlane_in_another_client(): void
    {
        $otherClient = Swimlane::factory()->create();

        $this->move($this->cards['A'], ['swimlane_id' => $otherClient->id, 'position' => 'top'])->assertSessionHasErrors('swimlane_id');

        $this->assertSame($this->todo->id, $this->cards['A']->fresh()->swimlane_id);
    }

    public function test_a_card_cannot_move_to_an_archived_swimlane(): void
    {
        $archived = Swimlane::factory()->for($this->board)->archived()->create();

        $this->move($this->cards['A'], ['swimlane_id' => $archived->id])->assertSessionHasErrors('swimlane_id');
    }

    public function test_neighbours_must_be_active_cards_in_the_target_swimlane(): void
    {
        $archived = Card::factory()->for($this->todo)->archived()->create();

        foreach ([$this->cards['X'], $archived, $this->cards['A']] as $neighbour) {
            $this->move($this->cards['A'], ['swimlane_id' => $this->todo->id, 'previous_card_id' => $neighbour->id])
                ->assertSessionHasErrors(['card' => 'Cards can only be placed next to other active cards in the target swimlane.']);
        }

        $this->assertSame(['A', 'B', 'C'], $this->titlesIn($this->todo));
    }

    public function test_neighbours_must_be_in_order(): void
    {
        $this->move($this->cards['A'], ['swimlane_id' => $this->todo->id, 'previous_card_id' => $this->cards['C']->id, 'next_card_id' => $this->cards['B']->id])
            ->assertSessionHasErrors(['card' => 'Those cards are not next to each other. Reload the board and try again.']);
    }

    public function test_an_unknown_position_is_rejected(): void
    {
        $this->move($this->cards['A'], ['swimlane_id' => $this->done->id, 'position' => 'middle'])->assertSessionHasErrors('position');
    }

    public function test_an_archived_card_cannot_be_moved(): void
    {
        $archived = Card::factory()->for($this->todo)->archived()->create();

        $this->move($archived, ['swimlane_id' => $this->done->id])->assertNotFound();
    }
}

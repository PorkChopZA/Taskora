<?php

namespace Tests\Feature\Client;

use App\Models\Board;
use App\Models\Card;
use App\Models\ChecklistItem;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChecklistItemMoveControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private Card $card;

    private User $member;

    /** @var array<string, ChecklistItem> */
    private array $items = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->create();
        $this->board = Board::factory()->for($this->client)->create();
        $this->card = Card::factory()->for(Swimlane::factory()->for($this->board))->create();
        $this->member = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;

        foreach (['A' => 1024, 'B' => 2048, 'C' => 3072] as $body => $position) {
            $this->items[$body] = ChecklistItem::factory()->for($this->card)->create(['body' => $body, 'position' => $position]);
        }
    }

    private function move(string $body, string $direction): void
    {
        $this->actingAs($this->member)
            ->patch(route('client.boards.cards.checklist.move', [$this->client, $this->board, $this->card, $this->items[$body]]), ['direction' => $direction])
            ->assertRedirect(route('client.boards.cards.show', [$this->client, $this->board, $this->card]).'#checklist');
    }

    /**
     * @return list<string>
     */
    private function order(): array
    {
        return $this->card->checklistItems()->pluck('body')->all();
    }

    public function test_moving_up_and_down_swaps_places(): void
    {
        $this->move('C', 'up');
        $this->assertSame(['A', 'C', 'B'], $this->order());

        $this->move('A', 'down');
        $this->assertSame(['C', 'A', 'B'], $this->order());

        $this->move('C', 'down');
        $this->move('C', 'down');
        $this->assertSame(['A', 'B', 'C'], $this->order());
    }

    public function test_moving_past_either_end_changes_nothing(): void
    {
        $this->move('A', 'up');
        $this->move('C', 'down');

        $this->assertSame(['A', 'B', 'C'], $this->order());
        $this->assertSame(1024, $this->items['A']->fresh()->position);
    }

    public function test_a_direction_is_required_and_reorders_are_not_recorded(): void
    {
        $this->actingAs($this->member)
            ->patch(route('client.boards.cards.checklist.move', [$this->client, $this->board, $this->card, $this->items['B']]), ['direction' => 'sideways'])
            ->assertSessionHasErrors('direction');

        $this->move('B', 'up');
        $this->assertSame(0, $this->card->activities()->count());
    }
}

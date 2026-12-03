<?php

namespace Tests\Feature\Client;

use App\Models\Board;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SwimlaneMoveControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private User $boardAdmin;

    /** @var array<string, Swimlane> */
    private array $lanes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->onPlan('team')->create();
        $this->board = Board::factory()->for($this->client)->create();
        $this->boardAdmin = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;
        $this->board->admins()->attach($this->boardAdmin, ['client_id' => $this->client->id]);

        foreach (['To do' => 1024, 'Doing' => 2048, 'Done' => 3072] as $name => $position) {
            $this->lanes[$name] = Swimlane::factory()->for($this->board)->create(['name' => $name, 'position' => $position]);
        }
    }

    /**
     * @return list<string>
     */
    private function order(): array
    {
        return $this->board->swimlanes()->active()->orderBy('position')->pluck('name')->all();
    }

    private function move(Swimlane $swimlane, ?Swimlane $previous, ?Swimlane $next): TestResponse
    {
        return $this->actingAs($this->boardAdmin)->patch(route('client.boards.swimlanes.move', [$this->client, $this->board, $swimlane]), array_filter([
            'previous_swimlane_id' => $previous?->id,
            'next_swimlane_id' => $next?->id,
        ]));
    }

    public function test_move_to_the_start(): void
    {
        $this->move($this->lanes['Done'], null, $this->lanes['To do'])
            ->assertRedirect(route('client.boards.show', [$this->client, $this->board]))
            ->assertSessionHas('status', 'Moved Done.');

        $this->assertSame(['Done', 'To do', 'Doing'], $this->order());
        $this->assertSame(512, $this->lanes['Done']->fresh()->position);
    }

    public function test_move_between_two_swimlanes_takes_the_midpoint(): void
    {
        $this->move($this->lanes['To do'], $this->lanes['Doing'], $this->lanes['Done']);

        $this->assertSame(['Doing', 'To do', 'Done'], $this->order());
        $this->assertSame(2560, $this->lanes['To do']->fresh()->position);
    }

    public function test_move_to_the_end(): void
    {
        $this->move($this->lanes['To do'], $this->lanes['Done'], null);

        $this->assertSame(['Doing', 'Done', 'To do'], $this->order());
        $this->assertSame(4096, $this->lanes['To do']->fresh()->position);
    }

    public function test_the_board_is_renumbered_when_there_is_no_gap_left(): void
    {
        $this->lanes['Doing']->forceFill(['position' => 1025])->save();

        $this->move($this->lanes['Done'], $this->lanes['To do'], $this->lanes['Doing']);

        $this->assertSame(['To do', 'Done', 'Doing'], $this->order());
        $this->assertSame([1024, 1536, 2048], $this->board->swimlanes()->orderBy('position')->pluck('position')->all());
    }

    public function test_drag_and_drop_requests_get_json(): void
    {
        $this->actingAs($this->boardAdmin)
            ->patchJson(route('client.boards.swimlanes.move', [$this->client, $this->board, $this->lanes['Done']]), ['next_swimlane_id' => $this->lanes['To do']->id])
            ->assertOk()
            ->assertExactJson(['id' => $this->lanes['Done']->id, 'position' => 512]);
    }

    public function test_neighbours_must_be_active_swimlanes_on_the_same_board(): void
    {
        $otherBoard = Swimlane::factory()->for(Board::factory()->for($this->client))->create();
        $archived = Swimlane::factory()->for($this->board)->archived()->create();

        foreach ([$otherBoard, $archived, $this->lanes['Done']] as $neighbour) {
            $this->move($this->lanes['Done'], $neighbour, null)
                ->assertSessionHasErrors(['swimlane' => 'Swimlanes can only be moved next to other active swimlanes on this board.']);
        }

        $this->assertSame(['To do', 'Doing', 'Done'], $this->order());
    }

    public function test_neighbours_must_be_in_order(): void
    {
        $this->move($this->lanes['To do'], $this->lanes['Done'], $this->lanes['Doing'])
            ->assertSessionHasErrors(['swimlane' => 'Those swimlanes are not next to each other. Reload the board and try again.']);

        $this->assertSame(['To do', 'Doing', 'Done'], $this->order());
    }
}

<?php

namespace Tests\Feature\Client;

use App\Enums\LabelColour;
use App\Models\Board;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SwimlaneColourControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private User $boardAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->onPlan(Plan::TEAM)->create();
        $this->board = Board::factory()->for($this->client)->create();
        $this->boardAdmin = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;
        $this->board->admins()->attach($this->boardAdmin, ['client_id' => $this->client->id]);
    }

    public function test_a_board_administrator_sets_and_clears_swimlane_header_colours(): void
    {
        $toDo = Swimlane::factory()->for($this->board)->create(['name' => 'To do']);
        $done = Swimlane::factory()->for($this->board)->create(['name' => 'Done', 'colour' => LabelColour::Green]);

        $this->actingAs($this->boardAdmin)
            ->put(route('client.boards.swimlane-colours.update', [$this->client, $this->board]), [
                'colours' => [$toDo->id => 'blue', $done->id => ''],
            ])
            ->assertRedirect(route('client.boards.edit', [$this->client, $this->board]).'#swimlanes')
            ->assertSessionHas('status', 'Saved the swimlane colours.');

        $this->assertSame(LabelColour::Blue, $toDo->fresh()->colour);
        $this->assertNull($done->fresh()->colour);
    }

    public function test_the_header_shows_the_swimlane_colour_on_the_board(): void
    {
        Swimlane::factory()->for($this->board)->create(['name' => 'Review', 'colour' => LabelColour::Purple]);

        $this->actingAs($this->boardAdmin)
            ->get(route('client.boards.show', [$this->client, $this->board]))
            ->assertOk()
            ->assertSee('bg-purple-100 text-purple-700', false);
    }

    public function test_a_colour_outside_the_label_colours_is_refused(): void
    {
        $swimlane = Swimlane::factory()->for($this->board)->create();

        $this->actingAs($this->boardAdmin)
            ->put(route('client.boards.swimlane-colours.update', [$this->client, $this->board]), ['colours' => [$swimlane->id => 'pink']])
            ->assertSessionHasErrorsIn('swimlaneColours', 'colours.'.$swimlane->id);

        $this->assertNull($swimlane->fresh()->colour);
    }

    public function test_swimlanes_of_other_boards_and_archived_swimlanes_are_left_alone(): void
    {
        $elsewhere = Swimlane::factory()->for(Board::factory()->for($this->client))->create();
        $archived = Swimlane::factory()->for($this->board)->archived()->create();

        $this->actingAs($this->boardAdmin)
            ->put(route('client.boards.swimlane-colours.update', [$this->client, $this->board]), [
                'colours' => [$elsewhere->id => 'red', $archived->id => 'red'],
            ])
            ->assertRedirect();

        $this->assertNull($elsewhere->fresh()->colour);
        $this->assertNull($archived->fresh()->colour);
    }

    public function test_only_board_administrators_change_colours_and_not_on_archived_boards(): void
    {
        $swimlane = Swimlane::factory()->for($this->board)->create();
        $member = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;
        $route = route('client.boards.swimlane-colours.update', [$this->client, $this->board]);

        $this->actingAs($member)->put($route, ['colours' => [$swimlane->id => 'red']])->assertForbidden();

        $this->board->forceFill(['archived_at' => now()])->save();
        $this->actingAs($this->boardAdmin)->put($route, ['colours' => [$swimlane->id => 'red']])->assertForbidden();

        $this->assertNull($swimlane->fresh()->colour);
    }
}

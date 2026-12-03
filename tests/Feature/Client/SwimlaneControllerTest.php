<?php

namespace Tests\Feature\Client;

use App\Models\Board;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SwimlaneControllerTest extends TestCase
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

    public function test_a_new_board_starts_with_to_do_doing_and_done(): void
    {
        $clientAdmin = Membership::factory()->for($this->client)->admin()->create()->user;

        $this->actingAs($clientAdmin)->post(route('client.boards.store', $this->client), ['name' => 'Website']);

        $board = Board::query()->where('name', 'Website')->sole();
        $this->assertSame(['To do', 'Doing', 'Done'], $board->swimlanes()->orderBy('position')->pluck('name')->all());
        $this->assertSame([1024, 2048, 3072], $board->swimlanes()->orderBy('position')->pluck('position')->all());
        $this->assertSame([$this->client->id], $board->swimlanes()->pluck('client_id')->unique()->values()->all());
    }

    public function test_a_board_administrator_adds_a_swimlane_at_the_right_hand_end(): void
    {
        Swimlane::factory()->for($this->board)->create(['position' => 2048]);
        Swimlane::factory()->for($this->board)->archived()->create(['position' => 9216]);

        $this->actingAs($this->boardAdmin)
            ->post(route('client.boards.swimlanes.store', [$this->client, $this->board]), ['name' => '  Review  '])
            ->assertRedirect(route('client.boards.show', [$this->client, $this->board]))
            ->assertSessionHas('status', 'Added Review.');

        $swimlane = Swimlane::query()->where('name', 'Review')->sole();
        $this->assertSame(3072, $swimlane->position);
        $this->assertSame($this->client->id, $swimlane->client_id);
    }

    public function test_the_first_swimlane_on_an_empty_board_gets_position_1024(): void
    {
        $this->actingAs($this->boardAdmin)->post(route('client.boards.swimlanes.store', [$this->client, $this->board]), ['name' => 'To do']);

        $this->assertSame(1024, Swimlane::sole()->position);
    }

    public function test_a_swimlane_needs_a_name_of_at_most_80_characters(): void
    {
        $this->actingAs($this->boardAdmin)->post(route('client.boards.swimlanes.store', [$this->client, $this->board]), ['name' => ' '])
            ->assertSessionHasErrors(['name' => 'The name field is required.']);
        $this->actingAs($this->boardAdmin)->post(route('client.boards.swimlanes.store', [$this->client, $this->board]), ['name' => str_repeat('a', 81)])
            ->assertSessionHasErrors('name');

        $this->assertSame(0, Swimlane::count());
    }

    public function test_the_add_swimlane_form_is_collapsed_until_its_name_is_refused(): void
    {
        $addStrip = function (string $html): string {
            $this->assertSame(1, preg_match('/<li[^>]*data-add-swimlane[^>]*>/', $html, $tag));

            return $tag[0];
        };

        $page = $this->actingAs($this->boardAdmin)->get(route('client.boards.show', [$this->client, $this->board]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/\sdata-collapsed[\s>]/', $addStrip($page));

        $page = $this->actingAs($this->boardAdmin)
            ->from(route('client.boards.show', [$this->client, $this->board]))
            ->followingRedirects()
            ->post(route('client.boards.swimlanes.store', [$this->client, $this->board]), ['name' => str_repeat('a', 81)])
            ->assertOk()
            ->assertSee('value="'.str_repeat('a', 81).'"', false)
            ->getContent();
        $this->assertDoesNotMatchRegularExpression('/\sdata-collapsed[\s>]/', $addStrip($page));
    }

    public function test_a_board_administrator_renames_a_swimlane(): void
    {
        $swimlane = Swimlane::factory()->for($this->board)->create(['name' => 'Doing']);

        $this->actingAs($this->boardAdmin)
            ->patch(route('client.boards.swimlanes.update', [$this->client, $this->board, $swimlane]), ['name' => 'In progress'])
            ->assertSessionHas('status', 'Renamed the swimlane to In progress.');

        $this->assertSame('In progress', $swimlane->fresh()->name);
    }

    public function test_an_archived_board_is_read_only(): void
    {
        $this->board->forceFill(['archived_at' => now()])->save();
        $swimlane = Swimlane::factory()->for($this->board)->create(['name' => 'Doing']);

        $this->actingAs($this->boardAdmin)->post(route('client.boards.swimlanes.store', [$this->client, $this->board]), ['name' => 'Review'])->assertForbidden();
        $this->actingAs($this->boardAdmin)->patch(route('client.boards.swimlanes.update', [$this->client, $this->board, $swimlane]), ['name' => 'X'])->assertForbidden();

        $this->assertSame(1, Swimlane::count());
        $this->assertSame('Doing', $swimlane->fresh()->name);
    }

    public function test_a_swimlane_from_another_board_gets_404(): void
    {
        $elsewhere = Swimlane::factory()->for(Board::factory()->for($this->client))->create(['name' => 'Other']);

        $this->actingAs($this->boardAdmin)
            ->patch(route('client.boards.swimlanes.update', [$this->client, $this->board, $elsewhere]), ['name' => 'Hacked'])
            ->assertNotFound();

        $this->assertSame('Other', $elsewhere->fresh()->name);
    }
}

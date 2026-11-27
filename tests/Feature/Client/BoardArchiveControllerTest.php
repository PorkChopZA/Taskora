<?php

namespace Tests\Feature\Client;

use App\Models\Board;
use App\Models\Client;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

class BoardArchiveControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->create();
    }

    private function member(): User
    {
        return Membership::factory()->for($this->client)->create()->user;
    }

    public function test_the_creator_can_archive_their_board(): void
    {
        Date::setTestNow('2026-11-27 10:00:00');
        $creator = $this->member();
        $board = Board::factory()->for($this->client)->for($creator, 'creator')->create(['name' => 'Website']);

        $this->actingAs($creator)
            ->post(route('client.boards.archive', [$this->client, $board]))
            ->assertRedirect(route('client.boards.index', $this->client))
            ->assertSessionHas('status', 'Archived Website. You can restore it from the archived boards below.');

        $this->assertTrue($board->fresh()->archived_at->equalTo('2026-11-27 10:00:00'));
    }

    public function test_a_client_administrator_can_archive_anyones_board(): void
    {
        $admin = Membership::factory()->admin()->for($this->client)->create()->user;
        $board = Board::factory()->for($this->client)->create();

        $this->actingAs($admin)->post(route('client.boards.archive', [$this->client, $board]))->assertRedirect();

        $this->assertTrue($board->fresh()->isArchived());
    }

    public function test_a_platform_administrator_can_archive_and_restore(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $board = Board::factory()->for($this->client)->create();

        $this->actingAs($platformAdmin)->post(route('client.boards.archive', [$this->client, $board]));
        $this->assertTrue($board->fresh()->isArchived());

        $this->actingAs($platformAdmin)->delete(route('client.boards.restore', [$this->client, $board]));
        $this->assertFalse($board->fresh()->isArchived());
    }

    public function test_a_member_cannot_archive_someone_elses_board(): void
    {
        $board = Board::factory()->for($this->client)->create();

        $this->actingAs($this->member())->post(route('client.boards.archive', [$this->client, $board]))->assertForbidden();

        $this->assertFalse($board->fresh()->isArchived());
    }

    public function test_a_creator_who_left_the_client_cannot_archive(): void
    {
        $membership = Membership::factory()->for($this->client)->create();
        $board = Board::factory()->for($this->client)->for($membership->user, 'creator')->create();
        $membership->delete();

        $this->actingAs($membership->user)->post(route('client.boards.archive', [$this->client, $board]))->assertNotFound();

        $this->assertFalse($board->fresh()->isArchived());
    }

    public function test_the_creator_can_restore_their_board(): void
    {
        $creator = $this->member();
        $board = Board::factory()->for($this->client)->for($creator, 'creator')->archived()->create(['name' => 'Website']);

        $this->actingAs($creator)
            ->delete(route('client.boards.restore', [$this->client, $board]))
            ->assertRedirect(route('client.boards.show', [$this->client, $board]))
            ->assertSessionHas('status', 'Restored Website.');

        $this->assertFalse($board->fresh()->isArchived());
    }

    public function test_a_member_cannot_restore_someone_elses_board(): void
    {
        $board = Board::factory()->for($this->client)->archived()->create();

        $this->actingAs($this->member())->delete(route('client.boards.restore', [$this->client, $board]))->assertForbidden();

        $this->assertTrue($board->fresh()->isArchived());
    }

    public function test_an_archived_board_shows_a_restore_button_only_to_those_allowed(): void
    {
        $creator = $this->member();
        $board = Board::factory()->for($this->client)->for($creator, 'creator')->archived()->create();

        $this->actingAs($creator)->get(route('client.boards.show', [$this->client, $board]))
            ->assertSee('This board was archived')
            ->assertSee('Restore board');

        $this->actingAs($this->member())->get(route('client.boards.show', [$this->client, $board]))
            ->assertSee('This board was archived')
            ->assertDontSee('Restore board');
    }
}

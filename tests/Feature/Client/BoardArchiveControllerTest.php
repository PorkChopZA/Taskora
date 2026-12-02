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

    private function boardAdminOf(Board $board): User
    {
        $boardAdmin = $this->member();
        $board->admins()->attach($boardAdmin, ['client_id' => $this->client->id]);
        $board->addMember($boardAdmin);

        return $boardAdmin;
    }

    public function test_a_board_administrator_can_archive_the_board(): void
    {
        Date::setTestNow('2026-11-27 10:00:00');
        $board = Board::factory()->for($this->client)->create(['name' => 'Website']);
        $boardAdmin = $this->boardAdminOf($board);

        $this->actingAs($boardAdmin)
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

    public function test_a_member_cannot_archive_a_board_they_do_not_administer(): void
    {
        $board = Board::factory()->for($this->client)->create();

        $this->actingAs($this->member())->post(route('client.boards.archive', [$this->client, $board]))->assertForbidden();

        $this->assertFalse($board->fresh()->isArchived());
    }

    public function test_a_creator_who_left_the_client_cannot_archive(): void
    {
        $membership = Membership::factory()->for($this->client)->create();
        $board = Board::factory()->for($this->client)->for($membership->user, 'creator')->create();
        $board->admins()->attach($membership->user, ['client_id' => $this->client->id]);
        $membership->delete();

        $this->actingAs($membership->user)->post(route('client.boards.archive', [$this->client, $board]))->assertNotFound();

        $this->assertFalse($board->fresh()->isArchived());
    }

    public function test_a_board_administrator_can_restore_the_board(): void
    {
        $board = Board::factory()->for($this->client)->archived()->create(['name' => 'Website']);
        $boardAdmin = $this->boardAdminOf($board);

        $this->actingAs($boardAdmin)
            ->delete(route('client.boards.restore', [$this->client, $board]))
            ->assertRedirect(route('client.boards.show', [$this->client, $board]))
            ->assertSessionHas('status', 'Restored Website.');

        $this->assertFalse($board->fresh()->isArchived());
    }

    public function test_a_member_cannot_restore_a_board_they_do_not_administer(): void
    {
        $board = Board::factory()->for($this->client)->archived()->create();

        $this->actingAs($this->member())->delete(route('client.boards.restore', [$this->client, $board]))->assertForbidden();

        $this->assertTrue($board->fresh()->isArchived());
    }

    public function test_an_archived_board_shows_a_restore_button_only_to_those_allowed(): void
    {
        $board = Board::factory()->for($this->client)->archived()->create();
        $boardAdmin = $this->boardAdminOf($board);

        $this->actingAs($boardAdmin)->get(route('client.boards.show', [$this->client, $board]))
            ->assertSee('This board was archived')
            ->assertSee('Restore board');

        $this->actingAs(Membership::factory()->for($this->client)->onBoards($board)->create()->user)->get(route('client.boards.show', [$this->client, $board]))
            ->assertSee('This board was archived')
            ->assertDontSee('Restore board');
    }
}

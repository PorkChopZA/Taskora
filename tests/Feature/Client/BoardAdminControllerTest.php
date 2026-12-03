<?php

namespace Tests\Feature\Client;

use App\Models\Board;
use App\Models\BoardAdmin;
use App\Models\Card;
use App\Models\Client;
use App\Models\Label;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Board administrators (ADR-17): who may change a board's structure, and how client administrators
 * choose them.
 */
class BoardAdminControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private User $member;

    private User $clientAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->onPlan('team')->create(['name' => 'Acme Design']);
        $this->board = Board::factory()->for($this->client)->create(['name' => 'Website']);
        $this->member = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;
        $this->clientAdmin = Membership::factory()->for($this->client)->admin()->create()->user;
    }

    private function listAsAdmin(User $user): void
    {
        $this->board->admins()->attach($user, ['client_id' => $this->client->id]);
    }

    /**
     * Every structural change, as [method, route name].
     *
     * @return array<string, array{string, string}>
     */
    public static function structuralRoutes(): array
    {
        return [
            'add swimlane' => ['post', 'client.boards.swimlanes.store'],
            'rename swimlane' => ['patch', 'client.boards.swimlanes.update'],
            'move swimlane' => ['patch', 'client.boards.swimlanes.move'],
            'archive swimlane' => ['post', 'client.boards.swimlanes.archive'],
            'restore swimlane' => ['delete', 'client.boards.swimlanes.restore'],
            'add label' => ['post', 'client.boards.labels.store'],
            'edit label' => ['patch', 'client.boards.labels.update'],
            'delete label' => ['delete', 'client.boards.labels.destroy'],
            'archive card' => ['post', 'client.boards.cards.archive'],
            'restore card' => ['delete', 'client.boards.cards.restore'],
            'board settings' => ['put', 'client.boards.update'],
            'archive board' => ['post', 'client.boards.archive'],
        ];
    }

    /**
     * @return array{string, array<string, mixed>}
     */
    private function request(string $route): array
    {
        $swimlane = Swimlane::factory()->for($this->board)->create(['name' => 'Doing', 'position' => 1024]);
        $card = Card::factory()->for($swimlane)->create();
        $label = Label::factory()->for($this->board)->create();

        $url = route($route, array_filter([
            'client' => $this->client,
            'board' => $this->board,
            'swimlane' => str_contains($route, 'swimlanes.') && $route !== 'client.boards.swimlanes.store' ? $swimlane : null,
            'card' => str_contains($route, '.cards.') ? $card : null,
            'label' => in_array($route, ['client.boards.labels.update', 'client.boards.labels.destroy'], true) ? $label : null,
        ]));

        return [$url, ['name' => 'Changed', 'colour' => 'red']];
    }

    #[DataProvider('structuralRoutes')]
    public function test_a_member_who_does_not_administer_the_board_gets_403(string $method, string $route): void
    {
        [$url, $data] = $this->request($route);

        $this->actingAs($this->member)->{$method}($url, $data)->assertForbidden();
    }

    #[DataProvider('structuralRoutes')]
    public function test_a_listed_board_administrator_is_allowed(string $method, string $route): void
    {
        $this->listAsAdmin($this->member);
        [$url, $data] = $this->request($route);

        $this->actingAs($this->member)->{$method}($url, $data)->assertRedirect();
    }

    #[DataProvider('structuralRoutes')]
    public function test_a_client_administrator_is_allowed_without_being_listed(string $method, string $route): void
    {
        [$url, $data] = $this->request($route);

        $this->actingAs($this->clientAdmin)->{$method}($url, $data)->assertRedirect();
    }

    public function test_members_still_add_and_move_cards(): void
    {
        $todo = Swimlane::factory()->for($this->board)->create(['position' => 1024]);
        $done = Swimlane::factory()->for($this->board)->create(['position' => 2048]);

        $this->actingAs($this->member)
            ->post(route('client.boards.swimlanes.cards.store', [$this->client, $this->board, $todo]), ['title' => 'Write brief'])
            ->assertRedirect();
        $card = Card::sole();

        $this->actingAs($this->member)
            ->patch(route('client.boards.cards.move', [$this->client, $this->board, $card]), ['swimlane_id' => $done->id])
            ->assertRedirect();

        $this->assertTrue($card->fresh()->swimlane->is($done));
    }

    public function test_a_member_does_not_see_the_archive_card_or_manage_labels_controls(): void
    {
        $card = Card::factory()->for(Swimlane::factory()->for($this->board))->create();

        $this->actingAs($this->member)->get(route('client.boards.cards.show', [$this->client, $this->board, $card]))
            ->assertOk()
            ->assertDontSee('Archive card')
            ->assertDontSee('Manage labels');

        $this->listAsAdmin($this->member);

        $this->actingAs($this->member)->get(route('client.boards.cards.show', [$this->client, $this->board, $card]))
            ->assertSee('Archive card')
            ->assertSee('Manage labels');
    }

    public function test_a_client_administrator_adds_a_board_administrator(): void
    {
        $this->actingAs($this->clientAdmin)
            ->post(route('client.boards.admins.store', [$this->client, $this->board]), ['user_id' => $this->member->id])
            ->assertRedirect(route('client.boards.edit', [$this->client, $this->board]).'#admins')
            ->assertSessionHas('status', "{$this->member->name} now administers Website.");

        $row = BoardAdmin::sole();
        $this->assertSame([$this->board->id, $this->member->id, $this->client->id], [$row->board_id, $row->user_id, $row->client_id]);
    }

    public function test_only_members_of_the_client_can_be_added_once(): void
    {
        $outsider = Membership::factory()->create()->user;

        $this->actingAs($this->clientAdmin)
            ->post(route('client.boards.admins.store', [$this->client, $this->board]), ['user_id' => $outsider->id])
            ->assertSessionHasErrors(['user_id' => 'Only members of Acme Design can administer its boards.']);

        $this->listAsAdmin($this->member);

        $this->actingAs($this->clientAdmin)
            ->post(route('client.boards.admins.store', [$this->client, $this->board]), ['user_id' => $this->member->id])
            ->assertSessionHasErrors(['user_id' => "{$this->member->name} already administers Website."]);

        $this->assertSame(1, BoardAdmin::count());
    }

    public function test_a_client_administrator_removes_a_board_administrator(): void
    {
        $this->listAsAdmin($this->member);

        $this->actingAs($this->clientAdmin)
            ->delete(route('client.boards.admins.destroy', [$this->client, $this->board, $this->member]))
            ->assertRedirect(route('client.boards.edit', [$this->client, $this->board]).'#admins')
            ->assertSessionHas('status', "{$this->member->name} no longer administers Website.");

        $this->assertSame(0, BoardAdmin::count());
    }

    public function test_a_board_administrator_cannot_choose_board_administrators(): void
    {
        $this->listAsAdmin($this->member);
        $colleague = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;

        $this->actingAs($this->member)
            ->post(route('client.boards.admins.store', [$this->client, $this->board]), ['user_id' => $colleague->id])
            ->assertForbidden();
        $this->actingAs($this->member)
            ->delete(route('client.boards.admins.destroy', [$this->client, $this->board, $this->member]))
            ->assertForbidden();

        $this->assertSame(1, BoardAdmin::count());
    }

    public function test_removing_someone_who_is_not_listed_gets_404(): void
    {
        $this->actingAs($this->clientAdmin)
            ->delete(route('client.boards.admins.destroy', [$this->client, $this->board, $this->member]))
            ->assertNotFound();
    }

    public function test_the_settings_page_lists_board_administrators_and_offers_only_unlisted_members(): void
    {
        $this->listAsAdmin($this->member);
        $colleague = Membership::factory()->for($this->client)->onBoards($this->board)->create(['user_id' => User::factory()->create(['name' => 'Zola Colleague'])])->user;

        $this->actingAs($this->clientAdmin)->get(route('client.boards.edit', [$this->client, $this->board]))
            ->assertOk()
            ->assertSee('Board administrators')
            ->assertSee('Add a board administrator')
            ->assertSee('<option value="'.$colleague->id.'">', false)
            ->assertDontSee('<option value="'.$this->member->id.'">', false)
            ->assertDontSee('<option value="'.$this->clientAdmin->id.'">', false);

        $this->actingAs($this->member)->get(route('client.boards.edit', [$this->client, $this->board]))
            ->assertOk()
            ->assertSee($this->member->name.' (you)')
            ->assertDontSee('Add a board administrator')
            ->assertDontSee(route('client.boards.admins.destroy', [$this->client, $this->board, $this->member]));
    }

    public function test_leaving_the_client_ends_board_administration(): void
    {
        $membership = Membership::query()->where('user_id', $this->member->id)->sole();
        $this->listAsAdmin($this->member);
        $elsewhere = Board::factory()->create();
        $elsewhere->admins()->attach($this->member, ['client_id' => $elsewhere->client_id]);

        $membership->delete();

        $this->assertSame([$elsewhere->id], BoardAdmin::query()->withoutGlobalScopes()->pluck('board_id')->all());
    }
}

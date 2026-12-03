<?php

namespace Tests\Feature\Client;

use App\Models\Board;
use App\Models\BoardMember;
use App\Models\Card;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Board access (ADR-30): client administrators choose which members see each board on its Settings page.
 */
class BoardMemberControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private User $clientAdmin;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->onPlan('team')->create(['name' => 'Acme Design']);
        $this->board = Board::factory()->for($this->client)->create(['name' => 'Website']);
        $this->clientAdmin = Membership::factory()->for($this->client)->admin()->for(User::factory()->state(['name' => 'Zanele Admin']))->create()->user;
        $this->member = Membership::factory()->for($this->client)->for(User::factory()->state(['name' => 'Aisha Patel']))->create()->user;
    }

    public function test_a_client_administrator_gives_a_member_access_and_the_member_then_sees_the_board(): void
    {
        $this->actingAs($this->member)->get(route('client.boards.show', [$this->client, $this->board]))->assertForbidden();

        $this->actingAs($this->clientAdmin)
            ->post(route('client.boards.members.store', [$this->client, $this->board]), ['user_id' => $this->member->id])
            ->assertRedirect(route('client.boards.edit', [$this->client, $this->board]).'#access')
            ->assertSessionHas('status', 'Aisha Patel now has access to Website.');

        $row = BoardMember::query()->withoutGlobalScopes()->sole();
        $this->assertSame([$this->client->id, $this->board->id, $this->member->id], [$row->client_id, $row->board_id, $row->user_id]);
        $this->actingAs($this->member)->get(route('client.boards.show', [$this->client, $this->board]))->assertOk();
    }

    public function test_only_members_of_the_client_can_be_given_access_and_only_once(): void
    {
        $outsider = Membership::factory()->create()->user;

        $this->actingAs($this->clientAdmin)
            ->post(route('client.boards.members.store', [$this->client, $this->board]), ['user_id' => $outsider->id])
            ->assertSessionHasErrors(['member_id' => 'Only members of Acme Design can be given access to its boards.']);

        $this->board->addMember($this->member);

        $this->actingAs($this->clientAdmin)
            ->post(route('client.boards.members.store', [$this->client, $this->board]), ['user_id' => $this->member->id])
            ->assertSessionHasErrors(['member_id' => 'Aisha Patel already has access to Website.']);

        $this->assertSame(1, BoardMember::query()->withoutGlobalScopes()->count());
    }

    public function test_members_and_board_administrators_cannot_change_who_has_access(): void
    {
        $boardAdmin = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;
        $this->board->admins()->attach($boardAdmin, ['client_id' => $this->client->id]);
        $this->board->addMember($this->member);
        $colleague = Membership::factory()->for($this->client)->create()->user;

        foreach ([$this->member, $boardAdmin] as $user) {
            $this->actingAs($user)
                ->post(route('client.boards.members.store', [$this->client, $this->board]), ['user_id' => $colleague->id])
                ->assertForbidden();
            $this->actingAs($user)
                ->delete(route('client.boards.members.destroy', [$this->client, $this->board, $this->member]))
                ->assertForbidden();
        }

        $this->assertFalse($this->board->hasMember($colleague));
        $this->assertTrue($this->board->hasMember($this->member));
    }

    public function test_removing_access_unassigns_unfollows_and_ends_board_administration_on_that_board_only(): void
    {
        $other = Board::factory()->for($this->client)->create();
        $card = Card::factory()->for(Swimlane::factory()->for($this->board))->create();
        $otherCard = Card::factory()->for(Swimlane::factory()->for($other))->create();
        foreach ([$this->board, $other] as $board) {
            $board->addMember($this->member);
            $board->admins()->attach($this->member, ['client_id' => $this->client->id]);
        }
        foreach ([$card, $otherCard] as $each) {
            $each->assignees()->attach($this->member, ['client_id' => $this->client->id]);
            $each->addFollower($this->member);
        }

        $this->actingAs($this->clientAdmin)
            ->delete(route('client.boards.members.destroy', [$this->client, $this->board, $this->member]))
            ->assertRedirect(route('client.boards.edit', [$this->client, $this->board]).'#access')
            ->assertSessionHas('status', 'Aisha Patel no longer has access to Website.');

        $this->assertFalse($this->board->members()->whereKey($this->member->id)->exists());
        $this->assertFalse($this->board->admins()->whereKey($this->member->id)->exists());
        $this->assertFalse($card->assignees()->whereKey($this->member->id)->exists());
        $this->assertFalse($card->followers()->whereKey($this->member->id)->exists());
        $this->assertTrue($other->members()->whereKey($this->member->id)->exists());
        $this->assertTrue($other->admins()->whereKey($this->member->id)->exists());
        $this->assertTrue($otherCard->assignees()->whereKey($this->member->id)->exists());
        $this->assertTrue($otherCard->followers()->whereKey($this->member->id)->exists());
        $this->actingAs($this->member)->get(route('client.boards.show', [$this->client, $this->board]))->assertForbidden();
    }

    public function test_removing_a_listed_client_administrator_keeps_their_assignments_because_they_still_see_the_board(): void
    {
        $this->board->addMember($this->clientAdmin);
        $card = Card::factory()->for(Swimlane::factory()->for($this->board))->create();
        $card->assignees()->attach($this->clientAdmin, ['client_id' => $this->client->id]);

        $this->actingAs($this->clientAdmin)
            ->delete(route('client.boards.members.destroy', [$this->client, $this->board, $this->clientAdmin]))
            ->assertRedirect();

        $this->assertFalse($this->board->members()->whereKey($this->clientAdmin->id)->exists());
        $this->assertTrue($card->assignees()->whereKey($this->clientAdmin->id)->exists());
    }

    public function test_a_person_without_access_to_the_board_cannot_be_removed_from_it(): void
    {
        $this->actingAs($this->clientAdmin)
            ->delete(route('client.boards.members.destroy', [$this->client, $this->board, $this->member]))
            ->assertNotFound();
    }

    public function test_making_a_member_a_board_administrator_gives_them_access(): void
    {
        $this->actingAs($this->clientAdmin)
            ->post(route('client.boards.admins.store', [$this->client, $this->board]), ['user_id' => $this->member->id])
            ->assertRedirect();

        $this->assertTrue($this->board->members()->whereKey($this->member->id)->exists());
        $this->actingAs($this->member)->get(route('client.boards.edit', [$this->client, $this->board]))->assertOk();
    }

    public function test_the_settings_page_lists_who_has_access_and_offers_the_other_members(): void
    {
        $this->board->addMember($this->member);
        Membership::factory()->for($this->client)->for(User::factory()->state(['name' => 'Sipho Nkosi']))->create();

        $this->actingAs($this->clientAdmin)->get(route('client.boards.edit', [$this->client, $this->board]))
            ->assertOk()
            ->assertSeeInOrder(['Board access', 'Zanele Admin', 'Client administrator', 'Aisha Patel', 'Remove', 'Give a member access', 'Sipho Nkosi', 'Labels'])
            ->assertSee(route('client.boards.members.destroy', [$this->client, $this->board, $this->member]), false);
    }

    public function test_a_board_administrator_sees_the_access_list_without_controls(): void
    {
        $this->board->addMember($this->member);
        $this->board->admins()->attach($this->member, ['client_id' => $this->client->id]);

        $this->actingAs($this->member)->get(route('client.boards.edit', [$this->client, $this->board]))
            ->assertOk()
            ->assertSee('Board access')
            ->assertDontSee('Give a member access')
            ->assertDontSee(route('client.boards.members.destroy', [$this->client, $this->board, $this->member]), false);
    }

    public function test_leaving_the_client_removes_board_access(): void
    {
        $membership = Membership::factory()->for($this->client)->onBoards($this->board)->create();

        $membership->delete();

        $this->assertFalse($this->board->members()->whereKey($membership->user_id)->exists());
    }
}

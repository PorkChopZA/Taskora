<?php

namespace Tests\Feature\Client;

use App\Models\Board;
use App\Models\Card;
use App\Models\CardFollower;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Following cards (ADR-26): the creator follows automatically, members follow and unfollow themselves, and
 * anyone who can change the card adds and removes other members.
 */
class CardFollowerControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private Swimlane $swimlane;

    private Card $card;

    private User $member;

    private User $colleague;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->client = Client::factory()->onPlan('team')->create(['name' => 'Acme Design']);
        $this->board = Board::factory()->for($this->client)->create();
        $this->swimlane = Swimlane::factory()->for($this->board)->create(['name' => 'To do']);
        $this->card = Card::factory()->for($this->swimlane)->create(['title' => 'Write brief']);
        $this->member = Membership::factory()->for($this->client)->onBoards($this->board)->for(User::factory()->state(['name' => 'Lerato Dlamini']))->create()->user;
        $this->colleague = Membership::factory()->for($this->client)->onBoards($this->board)->for(User::factory()->state(['name' => 'Aisha Patel']))->create()->user;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function follow(User $actor, array $data = []): TestResponse
    {
        return $this->actingAs($actor)->post(route('client.boards.cards.followers.store', [$this->client, $this->board, $this->card]), $data);
    }

    private function unfollow(User $actor, User $follower): TestResponse
    {
        return $this->actingAs($actor)->delete(route('client.boards.cards.followers.destroy', [$this->client, $this->board, $this->card, $follower]));
    }

    /**
     * @return list<string>
     */
    private function followerNames(): array
    {
        return $this->card->followers()->pluck('name')->all();
    }

    public function test_the_person_who_adds_a_card_follows_it(): void
    {
        $this->actingAs($this->member)
            ->post(route('client.boards.swimlanes.cards.store', [$this->client, $this->board, $this->swimlane]), ['title' => 'New card'])
            ->assertRedirect();

        $card = Card::query()->where('title', 'New card')->sole();
        $this->assertSame(['Lerato Dlamini'], $card->followers()->pluck('name')->all());
        $this->assertSame($this->client->id, CardFollower::query()->sole()->client_id);
        Mail::assertNothingQueued();
    }

    public function test_a_member_follows_and_unfollows_a_card_for_themselves(): void
    {
        $this->follow($this->member)
            ->assertRedirect(route('client.boards.cards.show', [$this->client, $this->board, $this->card]))
            ->assertSessionHas('status', "You're following Write brief.");
        $this->assertSame(['Lerato Dlamini'], $this->followerNames());

        $this->unfollow($this->member, $this->member)->assertSessionHas('status', "You've unfollowed Write brief.");
        $this->assertSame([], $this->followerNames());
        Mail::assertNothingQueued();
    }

    public function test_a_member_adds_and_removes_a_colleague_as_a_follower(): void
    {
        $this->follow($this->member, ['follower_id' => $this->colleague->id])->assertSessionHas('status', 'Aisha Patel now follows Write brief.');
        $this->follow($this->member);
        $this->assertSame(['Aisha Patel', 'Lerato Dlamini'], $this->followerNames());

        $this->unfollow($this->member, $this->colleague)->assertSessionHas('status', 'Aisha Patel no longer follows Write brief.');
        $this->assertSame(['Lerato Dlamini'], $this->followerNames());
        Mail::assertNothingQueued();
    }

    public function test_only_members_of_the_client_can_follow(): void
    {
        $outsider = Membership::factory()->create()->user;

        $this->follow($this->member, ['follower_id' => $outsider->id])->assertSessionHasErrors(['follower_id' => 'Only members of Acme Design can follow cards.']);
        $this->follow($this->member, ['follower_id' => 'not-a-uuid'])->assertSessionHasErrors('follower_id');
        $this->follow($outsider)->assertNotFound();

        $this->assertSame([], $this->followerNames());
    }

    public function test_someone_already_following_is_not_added_twice(): void
    {
        $this->follow($this->member);

        $this->follow($this->member)->assertSessionHasErrors(['follower_id' => 'You already follow this card.']);
        $this->follow($this->colleague, ['follower_id' => $this->member->id])->assertSessionHasErrors(['follower_id' => 'Lerato Dlamini already follows this card.']);
        $this->assertSame(['Lerato Dlamini'], $this->followerNames());
    }

    public function test_on_an_archived_board_members_follow_themselves_but_cannot_change_other_followers(): void
    {
        $this->card->addFollower($this->colleague);
        $this->board->forceFill(['archived_at' => now()])->save();

        $this->follow($this->member, ['follower_id' => $this->colleague->id])->assertForbidden();
        $this->unfollow($this->member, $this->colleague)->assertForbidden();
        $this->follow($this->member)->assertRedirect();
        $this->unfollow($this->colleague, $this->colleague)->assertRedirect();

        $this->assertSame(['Lerato Dlamini'], $this->followerNames());
    }

    public function test_an_archived_card_cannot_be_followed_but_can_be_unfollowed(): void
    {
        $this->card->addFollower($this->colleague);
        $this->card->forceFill(['archived_at' => now()])->save();

        $this->follow($this->member)->assertNotFound();
        $this->unfollow($this->colleague, $this->colleague)->assertRedirect();

        $this->assertSame([], $this->followerNames());
    }

    public function test_someone_who_does_not_follow_the_card_cannot_be_removed(): void
    {
        $this->unfollow($this->member, $this->colleague)->assertNotFound();
    }

    public function test_leaving_the_client_removes_your_follows_there_only(): void
    {
        $otherClient = Client::factory()->create();
        $otherCard = Card::factory()->for(Swimlane::factory()->for(Board::factory()->for($otherClient)))->create();
        Membership::factory()->for($otherClient)->for($this->colleague)->create();
        $this->card->addFollower($this->colleague);
        $otherCard->addFollower($this->colleague);

        Membership::query()->where('client_id', $this->client->id)->where('user_id', $this->colleague->id)->sole()->delete();

        $this->assertSame([], $this->followerNames());
        $this->assertTrue($otherCard->followers()->whereKey($this->colleague->id)->exists());
    }

    public function test_the_drawer_shows_the_follow_toggle_and_the_followers(): void
    {
        $panel = fn () => $this->actingAs($this->member)->get(route('client.cards.panel', [$this->client, $this->card]))->assertOk();

        $panel()->assertSee('Follow')->assertSee('aria-pressed="false"', false)->assertSee('Nobody follows this card.')->assertSee('Add follower');

        $this->card->addFollower($this->member);

        $panel()->assertSee('Following')->assertSee('aria-pressed="true"', false)->assertSee('Remove Lerato Dlamini as a follower');
    }

    public function test_the_drawer_shows_priority_then_assignees_then_followers_on_the_right(): void
    {
        $this->actingAs($this->member)->get(route('client.cards.panel', [$this->client, $this->card]))
            ->assertOk()
            ->assertSeeInOrder(['data-panel-section="priority"', '>Assigned to<', 'data-panel-section="followers"', 'data-panel-section="labels"'], false);
    }

    public function test_an_archived_boards_drawer_lets_you_follow_but_not_add_others(): void
    {
        $this->card->addFollower($this->colleague);
        $this->board->forceFill(['archived_at' => now()])->save();

        $this->actingAs($this->member)->get(route('client.cards.panel', [$this->client, $this->card]))
            ->assertOk()
            ->assertSee('aria-pressed="false"', false)
            ->assertSee('Aisha Patel')
            ->assertDontSee('Add follower')
            ->assertDontSee('Remove Aisha Patel as a follower');
    }
}

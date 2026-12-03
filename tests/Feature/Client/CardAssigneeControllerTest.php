<?php

namespace Tests\Feature\Client;

use App\Mail\CardAssignedMail;
use App\Models\Board;
use App\Models\Card;
use App\Models\CardAssignee;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CardAssigneeControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private Card $card;

    private User $member;

    private User $colleague;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->client = Client::factory()->onPlan('team')->create(['name' => 'Acme Design']);
        $this->board = Board::factory()->for($this->client)->create();
        $this->card = Card::factory()->for(Swimlane::factory()->for($this->board))->create(['title' => 'Write brief']);
        $this->member = Membership::factory()->for($this->client)->onBoards($this->board)->for(User::factory()->state(['name' => 'Lerato Dlamini']))->create()->user;
        $this->colleague = Membership::factory()->for($this->client)->onBoards($this->board)->for(User::factory()->state(['name' => 'Aisha Patel']))->create()->user;
    }

    private function assign(User $actor, string $userId): TestResponse
    {
        return $this->actingAs($actor)->post(route('client.boards.cards.assignees.store', [$this->client, $this->board, $this->card]), ['user_id' => $userId]);
    }

    public function test_a_member_assigns_a_colleague_who_gets_an_email(): void
    {
        $this->assign($this->member, $this->colleague->id)
            ->assertRedirect(route('client.boards.cards.show', [$this->client, $this->board, $this->card]))
            ->assertSessionHas('status', 'Assigned Aisha Patel.');

        $this->assertSame([$this->colleague->id], $this->card->assignees()->pluck('users.id')->all());
        $this->assertSame($this->client->id, CardAssignee::query()->sole()->client_id);
        Mail::assertQueued(CardAssignedMail::class, fn (CardAssignedMail $mail): bool => $mail->hasTo($this->colleague->email)
            && $mail->card->is($this->card)
            && $mail->assignedBy->is($this->member));
    }

    public function test_assigning_yourself_sends_no_email(): void
    {
        $this->assign($this->member, $this->member->id)->assertSessionHas('status', 'Assigned Lerato Dlamini.');

        $this->assertTrue($this->card->assignees()->whereKey($this->member->id)->exists());
        Mail::assertNothingQueued();
    }

    public function test_a_card_can_have_several_assignees(): void
    {
        $this->assign($this->member, $this->member->id);
        $this->assign($this->member, $this->colleague->id);

        $this->assertSame(['Aisha Patel', 'Lerato Dlamini'], $this->card->assignees()->pluck('name')->all());
    }

    public function test_someone_already_assigned_is_not_added_twice(): void
    {
        $this->assign($this->member, $this->colleague->id);
        $this->assign($this->member, $this->colleague->id)->assertSessionHasErrors(['user_id' => 'Aisha Patel is already assigned.']);

        $this->assertSame(1, $this->card->assignees()->count());
        Mail::assertQueuedCount(1);
    }

    public function test_only_members_of_the_client_can_be_assigned(): void
    {
        $outsider = Membership::factory()->create()->user;
        $noOne = User::factory()->create();

        $this->assign($this->member, $outsider->id)->assertSessionHasErrors(['user_id' => 'Only members of Acme Design can be assigned.']);
        $this->assign($this->member, $noOne->id)->assertSessionHasErrors('user_id');
        $this->assign($this->member, 'not-a-uuid')->assertSessionHasErrors('user_id');

        $this->assertSame(0, $this->card->assignees()->count());
        Mail::assertNothingQueued();
    }

    public function test_unassigning_removes_the_person_without_an_email(): void
    {
        $this->card->assignees()->attach($this->colleague->id, ['client_id' => $this->client->id]);

        $this->actingAs($this->member)
            ->delete(route('client.boards.cards.assignees.destroy', [$this->client, $this->board, $this->card, $this->colleague]))
            ->assertRedirect(route('client.boards.cards.show', [$this->client, $this->board, $this->card]))
            ->assertSessionHas('status', 'Unassigned Aisha Patel.');

        $this->assertSame(0, $this->card->assignees()->count());
        Mail::assertNothingQueued();
    }

    public function test_unassigning_someone_who_is_not_assigned_gets_404(): void
    {
        $this->actingAs($this->member)
            ->delete(route('client.boards.cards.assignees.destroy', [$this->client, $this->board, $this->card, $this->colleague]))
            ->assertNotFound();
    }

    public function test_an_archived_board_or_card_cannot_be_assigned(): void
    {
        $archivedCard = Card::factory()->for($this->card->swimlane)->archived()->create();
        $this->actingAs($this->member)
            ->post(route('client.boards.cards.assignees.store', [$this->client, $this->board, $archivedCard]), ['user_id' => $this->colleague->id])
            ->assertNotFound();

        $this->board->forceFill(['archived_at' => now()])->save();
        $this->assign($this->member, $this->colleague->id)->assertForbidden();

        $this->assertSame(0, CardAssignee::count());
    }

    public function test_the_card_panel_lists_assignees_and_offers_the_other_members(): void
    {
        $this->card->assignees()->attach($this->colleague->id, ['client_id' => $this->client->id]);
        Membership::factory()->create(['user_id' => User::factory()->create(['name' => 'Other Client Person'])]);

        $response = $this->actingAs($this->member)->get(route('client.boards.cards.show', [$this->client, $this->board, $this->card]))
            ->assertOk()
            ->assertSee('Unassign Aisha Patel')
            ->assertSee('<option value="'.$this->member->id.'">Lerato Dlamini (you)</option>', false)
            ->assertDontSee('Other Client Person');

        // The assign list leaves out Aisha, who is already assigned (the followers list may still offer her).
        $assignList = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR)->querySelector('#assign-user');
        $this->assertNull($assignList->querySelector('option[value="'.$this->colleague->id.'"]'));
        $this->assertNotNull($assignList->querySelector('option[value="'.$this->member->id.'"]'));
    }

    public function test_the_board_shows_assignees_on_the_card(): void
    {
        $this->card->assignees()->attach($this->colleague->id, ['client_id' => $this->client->id]);

        $this->actingAs($this->member)->get(route('client.boards.show', [$this->client, $this->board]))
            ->assertSee('title="Assigned to Aisha Patel"', false);
    }

    public function test_removing_someone_from_the_client_unassigns_them_there_only(): void
    {
        $elsewhere = Membership::factory()->for($this->colleague)->create();
        $otherCard = Card::factory()->for(Swimlane::factory()->for(Board::factory()->for($elsewhere->client)))->create();
        $otherCard->assignees()->attach($this->colleague->id, ['client_id' => $elsewhere->client_id]);
        $this->card->assignees()->attach($this->colleague->id, ['client_id' => $this->client->id]);

        Membership::query()->whereBelongsTo($this->client)->whereBelongsTo($this->colleague)->sole()->delete();

        $this->assertSame(0, $this->card->assignees()->count());
        $this->assertSame(1, $otherCard->assignees()->count());
    }
}

<?php

namespace Tests\Feature\Client;

use App\Billing\PlanLimits;
use App\Billing\Subscriptions;
use App\Mail\BillingNoticeMail;
use App\Models\Board;
use App\Models\Client;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * A client over its plan's limits chooses which boards and members to keep; everything else is read-only until it
 * chooses or upgrades (ADR-34).
 */
class PlanKeepTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private User $admin;

    private User $member;

    private Board $design;

    private Board $launch;

    protected function setUp(): void
    {
        parent::setUp();

        // On Free (1 board, 1 member) with 2 boards and 2 people.
        $this->client = Client::factory()->create(['name' => 'Acme Design']);
        $this->design = Board::factory()->for($this->client)->create(['name' => 'Design']);
        $this->launch = Board::factory()->for($this->client)->create(['name' => 'Launch']);
        $this->admin = Membership::factory()->for($this->client)->admin()->create()->user;
        $this->member = Membership::factory()->for($this->client)->onBoards($this->design, $this->launch)->create()->user;
    }

    private function addCard(User $user, Board $board): TestResponse
    {
        $swimlane = Swimlane::query()->where('board_id', $board->id)->first() ?? Swimlane::factory()->for($board)->create(['client_id' => $this->client->id]);

        return $this->actingAs($user)->post(route('client.boards.swimlanes.cards.store', [$this->client, $board, $swimlane]), ['title' => 'New card']);
    }

    /**
     * @param  list<Board>  $boards
     * @param  list<User>  $members
     */
    private function keep(User $user, array $boards, array $members): TestResponse
    {
        return $this->actingAs($user)->put(route('client.plan.keep.update', $this->client), [
            'boards' => collect($boards)->pluck('id')->all(),
            'members' => collect($members)->pluck('id')->all(),
        ]);
    }

    public function test_an_over_limit_client_is_read_only_until_an_administrator_chooses(): void
    {
        $this->addCard($this->admin, $this->design)->assertSessionHasErrors(['plan' => 'Acme Design is on Free, which allows 1 board and 1 member. Everything is read-only until an administrator chooses what to keep on the Plan page.']);
        $this->addCard($this->member, $this->launch)->assertSessionHasErrors('plan');

        $this->actingAs($this->member)->get(route('client.boards.show', [$this->client, $this->design]))
            ->assertOk()
            ->assertSee('Read-only until an administrator chooses what to keep on the plan.');
        $this->actingAs($this->admin)->get(route('client.boards.index', $this->client))
            ->assertOk()
            ->assertSee(route('client.plan.keep', $this->client))
            ->assertSee('Not on your plan');

        // What gets them out of it stays open.
        $this->actingAs($this->admin)->get(route('client.plan.keep', $this->client))->assertOk()->assertSee('Until you choose, every board and member is read-only.');
        $this->actingAs($this->member)->get(route('client.plan.keep', $this->client))->assertForbidden();
    }

    public function test_after_choosing_only_what_is_kept_can_be_changed(): void
    {
        $this->keep($this->admin, [$this->design], [$this->admin])->assertRedirect(route('client.plan.show', $this->client))->assertSessionHasNoErrors();

        $this->addCard($this->admin, $this->design)->assertSessionHasNoErrors();
        $this->addCard($this->admin, $this->launch)->assertSessionHasErrors(['plan' => "Launch isn't kept on Acme Design's plan, so it's read-only."]);
        $this->addCard($this->member, $this->design)->assertSessionHasErrors(['plan' => 'Acme Design is on Free, which allows 1 board and 1 member. Your access is read-only on this plan.']);

        $this->actingAs($this->admin)->get(route('client.boards.show', [$this->client, $this->launch]))
            ->assertOk()
            ->assertSee("Launch isn't kept on Acme Design's plan, so it's read-only.", false);
        $this->actingAs($this->member)->get(route('client.boards.show', [$this->client, $this->design]))
            ->assertOk()
            ->assertSee('Your access is read-only on this plan.');

        $limits = new PlanLimits;
        $this->assertTrue($limits->hasValidNomination($this->client->fresh()));
        $this->assertFalse(Gate::forUser($this->admin)->allows('updateContents', $this->launch->fresh()));
        $this->assertFalse(Gate::forUser($this->member)->allows('updateContents', $this->design->fresh()));
    }

    public function test_the_choice_must_fit_the_plan_and_keep_an_administrator(): void
    {
        $this->keep($this->admin, [], [$this->admin])->assertSessionHasErrors(['boards' => 'Choose between 1 and 1 board.']);
        $this->keep($this->admin, [$this->design, $this->launch], [$this->admin])->assertSessionHasErrors(['boards' => 'Choose between 1 and 1 board.']);
        $this->keep($this->admin, [$this->design], [$this->admin, $this->member])->assertSessionHasErrors(['members' => 'Choose at most 1 member.']);
        $this->keep($this->admin, [$this->design], [$this->member])->assertSessionHasErrors(['members' => 'Keep at least one administrator, so someone can manage the client.']);

        $otherAdmin = Membership::factory()->for($this->client)->admin()->create()->user;
        $this->keep($this->admin, [$this->design], [$otherAdmin])->assertSessionHasErrors(['members' => 'Keep yourself, or ask another administrator to choose.']);

        $this->assertNull($this->client->fresh()->plan_nominated_at);
    }

    public function test_the_choice_can_change_once_every_30_days(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->keep($this->admin, [$this->design], [$this->admin])->assertSessionHasNoErrors();

        $this->travel(10)->days();
        $this->actingAs($this->admin)->get(route('client.plan.keep', $this->client))->assertOk()->assertSee('You can change this again on');
        $this->keep($this->admin, [$this->launch], [$this->admin])->assertSessionHasErrors('keep');
        $this->assertNotNull($this->design->fresh()->kept_at);

        $this->travel(20)->days();
        $this->keep($this->admin, [$this->launch], [$this->admin])->assertSessionHasNoErrors();
        $this->assertNull($this->design->fresh()->kept_at);
        $this->assertNotNull($this->launch->fresh()->kept_at);
    }

    public function test_a_platform_administrator_can_lift_the_30_day_wait(): void
    {
        $this->keep($this->admin, [$this->design], [$this->admin])->assertSessionHasNoErrors();
        $platformAdmin = User::factory()->platformAdmin()->create();

        $this->actingAs($platformAdmin)->get(route('admin.billing.index'))->assertOk()->assertSee('Let them choose again');
        $this->actingAs($platformAdmin)->delete(route('admin.clients.plan.keep-wait.destroy', $this->client))->assertSessionHas('status', 'Acme Design can choose what to keep again.');

        $this->keep($this->admin, [$this->launch], [$this->admin])->assertSessionHasNoErrors();
        $this->assertNotNull($this->launch->fresh()->kept_at);
    }

    public function test_a_choice_that_no_longer_fits_makes_everything_read_only_again(): void
    {
        $this->client->forceFill(['plan_nominated_at' => now()])->save();
        $this->design->forceFill(['kept_at' => now()])->save();
        $this->launch->forceFill(['kept_at' => now()])->save();
        $this->client->memberships()->where('user_id', $this->admin->id)->update(['kept_at' => now()]);

        $limits = new PlanLimits;
        $this->assertTrue($limits->needsNomination($this->client->fresh()));
        $this->assertNull($limits->nextNominationAt($this->client->fresh()));
        $this->addCard($this->admin, $this->design)->assertSessionHasErrors('plan');
        $this->keep($this->admin, [$this->launch], [$this->admin])->assertSessionHasNoErrors();
    }

    public function test_a_bigger_plan_or_fewer_boards_and_people_unlocks_everything(): void
    {
        $this->client->memberships()->where('user_id', $this->member->id)->delete();
        $this->launch->forceFill(['archived_at' => now()])->save();

        $this->addCard($this->admin, $this->design)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get(route('client.plan.keep', $this->client))->assertRedirect(route('client.plan.show', $this->client));

        // Restoring would put the client over its board limit again.
        $this->actingAs($this->admin)->delete(route('client.boards.restore', [$this->client, $this->launch]))->assertForbidden();

        app(Subscriptions::class)->setManually($this->client, Plan::query()->where('code', Plan::STANDARD)->firstOrFail(), 1, User::factory()->platformAdmin()->create());
        $this->actingAs($this->admin)->delete(route('client.boards.restore', [$this->client, $this->launch]))->assertSessionHasNoErrors();
    }

    public function test_members_who_are_not_kept_cant_be_given_new_work(): void
    {
        // Within Free's board limit, over its member limit: only the people are chosen.
        $this->launch->forceFill(['archived_at' => now()])->save();
        $this->keep($this->admin, [], [$this->admin])->assertSessionHasNoErrors();
        $other = $this->design;

        $limits = new PlanLimits;
        $this->assertFalse($limits->needsNomination($this->client->fresh()));
        $this->assertSame([$this->member->id], $limits->unkeptMemberIds($this->client->fresh()));

        $this->actingAs($this->admin)->post(route('client.boards.members.store', [$this->client, $other]), ['user_id' => $this->member->id])
            ->assertSessionHasErrors(['member_id' => "{$this->member->name} isn't kept on Acme Design's plan, so they can't be given access to boards."]);
        $this->actingAs($this->admin)->post(route('client.boards.admins.store', [$this->client, $other]), ['user_id' => $this->member->id])
            ->assertSessionHasErrors('user_id');

        $this->addCard($this->admin, $this->design)->assertSessionHasNoErrors();
        $card = $this->design->cards()->sole();
        $this->actingAs($this->admin)->post(route('client.boards.cards.assignees.store', [$this->client, $this->design, $card]), ['user_id' => $this->member->id])
            ->assertSessionHasErrors('user_id');
        $panel = $this->actingAs($this->admin)->get(route('client.cards.panel', [$this->client, $card]))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/<select id="assign-user".*?<\/select>/s', $panel, $assignPicker));
        $this->assertStringNotContainsString($this->member->id, $assignPicker[0]);
        $this->assertStringContainsString($this->admin->id, $assignPicker[0]);
    }

    public function test_an_invitation_cant_be_accepted_without_room(): void
    {
        $token = 'a-test-token-that-is-long-enough-to-look-real-0123456789abcdef';
        Invitation::factory()->for($this->client)->withToken($token)->create(['email' => 'aisha@example.com']);

        $this->get(route('invitations.show', $token))->assertStatus(409)->assertSee('Acme Design has no room for another member');
        $this->post(route('invitations.accept', $token), ['name' => 'Aisha Patel', 'password' => 'a-good-password', 'password_confirmation' => 'a-good-password'])
            ->assertStatus(409);
        $this->assertDatabaseMissing('users', ['email' => 'aisha@example.com']);
    }

    public function test_administrators_are_told_when_the_plan_drops_and_old_choices_are_cleared(): void
    {
        Mail::fake();
        $platformAdmin = User::factory()->platformAdmin()->create();
        $subscriptions = app(Subscriptions::class);

        $subscriptions->setManually($this->client, Plan::query()->where('code', Plan::TEAM)->firstOrFail(), 5, $platformAdmin);
        Mail::assertNothingQueued();

        $subscriptions->setManually($this->client, Plan::query()->where('code', Plan::FREE)->firstOrFail(), 1, $platformAdmin);
        Mail::assertQueued(BillingNoticeMail::class, fn (BillingNoticeMail $mail): bool => $mail->heading === 'Choose what to keep on your i2wT plan' && $mail->hasTo($this->admin->email));

        $this->assertSame(['overdue' => 0, 'read_only' => 0, 'ended' => 0, 'dropped' => 0, 'cleared' => 0, 'need_choice' => 1], $subscriptions->runDaily());

        $this->keep($this->admin, [$this->design], [$this->admin])->assertSessionHasNoErrors();
        $subscriptions->setManually($this->client, Plan::query()->where('code', Plan::TEAM)->firstOrFail(), 5, $platformAdmin);
        $this->assertSame(1, $subscriptions->runDaily()['cleared']);
        $this->assertNull($this->client->fresh()->plan_nominated_at);
        $this->assertNull($this->design->fresh()->kept_at);
    }
}

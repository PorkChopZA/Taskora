<?php

namespace Tests\Feature\Client;

use App\Enums\Role;
use App\Mail\InvitationMail;
use App\Models\Board;
use App\Models\Client;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class InvitationControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->client = Client::factory()->onPlan(Plan::TEAM)->create(['name' => 'Acme Design']);
        $this->admin = Membership::factory()->admin()->for($this->client)->create()->user;
    }

    public function test_an_administrator_invites_someone_and_the_email_carries_a_working_link(): void
    {
        Date::setTestNow('2026-11-27 10:00:00');

        $this->actingAs($this->admin)
            ->post(route('client.invitations.store', $this->client), ['email' => '  Aisha@Example.com ', 'role' => 'member'])
            ->assertRedirect(route('client.members.index', $this->client))
            ->assertSessionHas('status', 'Invitation sent to aisha@example.com.');

        $invitation = Invitation::sole();
        $this->assertSame('aisha@example.com', $invitation->email);
        $this->assertSame(Role::Member, $invitation->role);
        $this->assertTrue($invitation->inviter->is($this->admin));
        $this->assertTrue($invitation->expires_at->equalTo('2026-12-04 10:00:00'));

        Mail::assertSent(InvitationMail::class, function (InvitationMail $mail) use ($invitation): bool {
            $this->assertNotSame($mail->token, $invitation->token_hash);
            $this->assertTrue(Invitation::findByToken($mail->token)->is($invitation));
            $mail->assertSeeInHtml(route('invitations.show', $mail->token));

            return $mail->hasTo('aisha@example.com');
        });
    }

    public function test_inviting_the_same_email_again_revokes_the_earlier_link(): void
    {
        $this->actingAs($this->admin)->post(route('client.invitations.store', $this->client), ['email' => 'aisha@example.com', 'role' => 'member']);
        $this->actingAs($this->admin)->post(route('client.invitations.store', $this->client), ['email' => 'aisha@example.com', 'role' => 'admin']);

        $this->assertSame(1, Invitation::query()->open()->count());
        $this->assertSame(Role::Admin, Invitation::query()->open()->sole()->role);
        $this->assertSame(1, Invitation::query()->whereNotNull('revoked_at')->count());
    }

    public function test_someone_who_is_already_a_member_cannot_be_invited(): void
    {
        Membership::factory()->for($this->client)->for(User::factory()->state(['email' => 'aisha@example.com']))->create();

        $this->actingAs($this->admin)
            ->post(route('client.invitations.store', $this->client), ['email' => 'AISHA@example.com', 'role' => 'member'])
            ->assertSessionHasErrors(['email' => 'aisha@example.com is already a member of Acme Design.']);

        Mail::assertNothingSent();
    }

    public function test_an_invalid_email_or_role_is_rejected(): void
    {
        $this->actingAs($this->admin)
            ->post(route('client.invitations.store', $this->client), ['email' => 'not-an-email', 'role' => 'owner'])
            ->assertSessionHasErrors(['email', 'role']);

        $this->assertSame(0, Invitation::count());
    }

    public function test_resend_replaces_the_link_with_a_new_one(): void
    {
        $old = Invitation::factory()->for($this->client)->withToken('old-token')->create(['email' => 'aisha@example.com']);

        $this->actingAs($this->admin)
            ->post(route('client.invitations.resend', [$this->client, $old]))
            ->assertSessionHas('status', 'Sent a new invitation to aisha@example.com. The earlier link no longer works.');

        $this->assertNotNull($old->fresh()->revoked_at);
        Mail::assertSent(InvitationMail::class, fn (InvitationMail $mail): bool => $mail->token !== 'old-token' && Invitation::findByToken($mail->token)->isOpen());
    }

    public function test_resending_a_closed_invitation_gets_404(): void
    {
        $revoked = Invitation::factory()->for($this->client)->revoked()->create();

        $this->actingAs($this->admin)->post(route('client.invitations.resend', [$this->client, $revoked]))->assertNotFound();
        Mail::assertNothingSent();
    }

    public function test_revoke_stops_the_link_working(): void
    {
        $invitation = Invitation::factory()->for($this->client)->create(['email' => 'aisha@example.com']);

        $this->actingAs($this->admin)
            ->delete(route('client.invitations.destroy', [$this->client, $invitation]))
            ->assertSessionHas('status', 'Revoked the invitation for aisha@example.com.');

        $this->assertFalse($invitation->fresh()->isOpen());
    }

    public function test_an_invitation_from_another_client_gets_404(): void
    {
        $elsewhere = Invitation::factory()->create();

        $this->actingAs($this->admin)->delete(route('client.invitations.destroy', [$this->client, $elsewhere]))->assertNotFound();
        $this->actingAs($this->admin)->post(route('client.invitations.resend', [$this->client, $elsewhere]))->assertNotFound();

        $this->assertTrue($elsewhere->fresh()->isOpen());
    }

    public function test_members_who_are_not_administrators_cannot_invite(): void
    {
        $member = Membership::factory()->for($this->client)->create()->user;

        $this->actingAs($member)
            ->post(route('client.invitations.store', $this->client), ['email' => 'aisha@example.com', 'role' => 'admin'])
            ->assertForbidden();

        Mail::assertNothingSent();
    }

    public function test_an_invitation_carries_the_ticked_boards_of_this_client_only(): void
    {
        $website = Board::factory()->for($this->client)->create(['name' => 'Website']);
        Board::factory()->for($this->client)->create(['name' => 'Payroll']);
        $elsewhere = Board::factory()->create();

        $this->actingAs($this->admin)->get(route('client.members.index', $this->client))
            ->assertSee('Boards they can see')
            ->assertSee('value="'.$website->id.'"', false);

        $this->actingAs($this->admin)
            ->post(route('client.invitations.store', $this->client), ['email' => 'aisha@example.com', 'role' => 'member', 'boards' => [$elsewhere->id]])
            ->assertSessionHasErrors('boards.0');
        $this->assertSame(0, Invitation::count());

        $this->actingAs($this->admin)
            ->post(route('client.invitations.store', $this->client), ['email' => 'aisha@example.com', 'role' => 'member', 'boards' => [$website->id]])
            ->assertSessionHasNoErrors();

        $this->assertSame([$website->id], Invitation::sole()->boards()->pluck('boards.id')->all());
        $this->actingAs($this->admin)->get(route('client.members.index', $this->client))->assertSee('Boards: Website');
    }

    public function test_resending_keeps_the_invitations_boards(): void
    {
        $website = Board::factory()->for($this->client)->create(['name' => 'Website']);
        Invitation::send($this->client, 'aisha@example.com', Role::Member, $this->admin, [$website->id]);
        $old = Invitation::query()->open()->sole();

        $this->actingAs($this->admin)->post(route('client.invitations.resend', [$this->client, $old]))->assertRedirect();

        $this->assertSame([$website->id], Invitation::query()->open()->sole()->boards()->pluck('boards.id')->all());
    }
}

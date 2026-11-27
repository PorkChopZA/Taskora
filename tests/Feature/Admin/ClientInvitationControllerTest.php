<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Mail\InvitationMail;
use App\Models\Client;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ClientInvitationControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    public function test_a_platform_admin_invites_a_client_administrator(): void
    {
        $admin = User::factory()->platformAdmin()->create();
        $client = Client::factory()->create();

        $this->actingAs($admin)
            ->post(route('admin.clients.invitations.store', $client), ['email' => 'Owner@Acme.test'])
            ->assertRedirect(route('admin.clients.edit', $client))
            ->assertSessionHas('status', 'Invitation sent to owner@acme.test.');

        $invitation = Invitation::sole();
        $this->assertTrue($invitation->client->is($client));
        $this->assertSame(Role::Admin, $invitation->role);
        Mail::assertSent(InvitationMail::class, fn (InvitationMail $mail): bool => $mail->hasTo('owner@acme.test'));
    }

    public function test_the_edit_page_lists_administrators_and_pending_invitations(): void
    {
        $client = Client::factory()->create();
        Membership::factory()->admin()->for($client)->for(User::factory()->state(['name' => 'Lerato Dlamini']))->create();
        Invitation::factory()->admin()->for($client)->create(['email' => 'pending@acme.test']);

        $this->actingAs(User::factory()->platformAdmin()->create())
            ->get(route('admin.clients.edit', $client))
            ->assertOk()
            ->assertSee('Lerato Dlamini')
            ->assertSee('pending@acme.test');
    }

    public function test_an_existing_administrator_cannot_be_invited_again(): void
    {
        $client = Client::factory()->create();
        Membership::factory()->admin()->for($client)->for(User::factory()->state(['email' => 'owner@acme.test']))->create();

        $this->actingAs(User::factory()->platformAdmin()->create())
            ->post(route('admin.clients.invitations.store', $client), ['email' => 'owner@acme.test'])
            ->assertSessionHasErrorsIn('invitation', ['email' => 'That person is already an administrator of this client.']);

        Mail::assertNothingSent();
    }

    public function test_a_platform_admin_can_revoke_a_pending_invitation(): void
    {
        $client = Client::factory()->create();
        $invitation = Invitation::factory()->admin()->for($client)->create();

        $this->actingAs(User::factory()->platformAdmin()->create())
            ->delete(route('admin.clients.invitations.destroy', [$client, $invitation]))
            ->assertRedirect(route('admin.clients.edit', $client));

        $this->assertFalse($invitation->fresh()->isOpen());
    }

    public function test_an_invitation_from_another_client_gets_404(): void
    {
        $client = Client::factory()->create();
        $elsewhere = Invitation::factory()->create();

        $this->actingAs(User::factory()->platformAdmin()->create())
            ->delete(route('admin.clients.invitations.destroy', [$client, $elsewhere]))
            ->assertNotFound();
    }

    public function test_users_who_are_not_platform_admins_cannot_invite_administrators(): void
    {
        $client = Client::factory()->create();
        $clientAdmin = Membership::factory()->admin()->for($client)->create()->user;

        $this->actingAs($clientAdmin)
            ->post(route('admin.clients.invitations.store', $client), ['email' => 'someone@acme.test'])
            ->assertForbidden();

        Mail::assertNothingSent();
    }
}

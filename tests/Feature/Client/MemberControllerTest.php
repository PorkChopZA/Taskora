<?php

namespace Tests\Feature\Client;

use App\Enums\Role;
use App\Models\Client;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Membership $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->create(['name' => 'Acme Design']);
        $this->admin = Membership::factory()->admin()->for($this->client)->for(User::factory()->state(['name' => 'Lerato Dlamini']))->create();
    }

    public function test_index_lists_administrators_first_then_members_and_open_invitations(): void
    {
        Membership::factory()->for($this->client)->for(User::factory()->state(['name' => 'Aisha Patel']))->create();
        Invitation::factory()->for($this->client)->create(['email' => 'pending@example.com']);
        Invitation::factory()->for($this->client)->revoked()->create(['email' => 'revoked@example.com']);
        Invitation::factory()->for($this->client)->expired()->create(['email' => 'expired@example.com']);

        $this->actingAs($this->admin->user)->get(route('client.members.index', $this->client))
            ->assertOk()
            ->assertSeeInOrder(['Lerato Dlamini', 'Aisha Patel', 'pending@example.com'])
            ->assertDontSee('revoked@example.com')
            ->assertDontSee('expired@example.com');
    }

    public function test_an_administrator_can_make_a_member_an_administrator(): void
    {
        $member = Membership::factory()->for($this->client)->for(User::factory()->state(['name' => 'Aisha Patel']))->create();

        $this->actingAs($this->admin->user)
            ->patch(route('client.members.update', [$this->client, $member]), ['role' => 'admin'])
            ->assertRedirect(route('client.members.index', $this->client))
            ->assertSessionHas('status', 'Aisha Patel is now an administrator.');

        $this->assertSame(Role::Admin, $member->fresh()->role);
    }

    public function test_an_administrator_can_step_down_when_another_administrator_remains(): void
    {
        Membership::factory()->admin()->for($this->client)->create();

        $this->actingAs($this->admin->user)
            ->patch(route('client.members.update', [$this->client, $this->admin]), ['role' => 'member'])
            ->assertSessionHasNoErrors();

        $this->assertSame(Role::Member, $this->admin->fresh()->role);
    }

    public function test_the_last_administrator_cannot_be_demoted(): void
    {
        $this->actingAs($this->admin->user)
            ->from(route('client.members.index', $this->client))
            ->patch(route('client.members.update', [$this->client, $this->admin]), ['role' => 'member'])
            ->assertSessionHasErrors(['membership' => 'Acme Design must keep at least one administrator. Make someone else an administrator first.']);

        $this->assertSame(Role::Admin, $this->admin->fresh()->role);
    }

    public function test_an_unknown_role_is_rejected(): void
    {
        $member = Membership::factory()->for($this->client)->create();

        $this->actingAs($this->admin->user)
            ->patch(route('client.members.update', [$this->client, $member]), ['role' => 'owner'])
            ->assertSessionHasErrors('role');
    }

    public function test_an_administrator_can_remove_a_member(): void
    {
        $member = Membership::factory()->for($this->client)->for(User::factory()->state(['name' => 'Aisha Patel']))->create();

        $this->actingAs($this->admin->user)
            ->delete(route('client.members.destroy', [$this->client, $member]))
            ->assertRedirect(route('client.members.index', $this->client))
            ->assertSessionHas('status', 'Removed Aisha Patel from Acme Design.');

        $this->assertModelMissing($member);
        $this->assertModelExists($member->user);
    }

    public function test_the_last_administrator_cannot_be_removed(): void
    {
        $this->actingAs($this->admin->user)
            ->delete(route('client.members.destroy', [$this->client, $this->admin]))
            ->assertSessionHasErrors('membership');

        $this->assertModelExists($this->admin);
    }

    public function test_an_administrator_who_leaves_goes_back_to_their_client_list(): void
    {
        Membership::factory()->admin()->for($this->client)->create();

        $this->actingAs($this->admin->user)
            ->delete(route('client.members.destroy', [$this->client, $this->admin]))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status', 'You have left Acme Design.');
    }

    public function test_a_membership_from_another_client_gets_404(): void
    {
        $elsewhere = Membership::factory()->create();

        $this->actingAs($this->admin->user)->patch(route('client.members.update', [$this->client, $elsewhere]), ['role' => 'admin'])->assertNotFound();
        $this->actingAs($this->admin->user)->delete(route('client.members.destroy', [$this->client, $elsewhere]))->assertNotFound();

        $this->assertSame(Role::Member, $elsewhere->fresh()->role);
    }

    public function test_members_who_are_not_administrators_cannot_change_roles_or_remove_people(): void
    {
        $member = Membership::factory()->for($this->client)->create();

        $this->actingAs($member->user)->patch(route('client.members.update', [$this->client, $member]), ['role' => 'admin'])->assertForbidden();
        $this->actingAs($member->user)->delete(route('client.members.destroy', [$this->client, $this->admin]))->assertForbidden();

        $this->assertSame(Role::Member, $member->fresh()->role);
        $this->assertModelExists($this->admin);
    }
}

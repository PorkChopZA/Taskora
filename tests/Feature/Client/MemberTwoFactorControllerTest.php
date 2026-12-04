<?php

namespace Tests\Feature\Client;

use App\Enums\Role;
use App\Mail\TwoFactorResetMail;
use App\Models\Client;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MemberTwoFactorControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->create(['name' => 'Acme Design']);
        $this->admin = Membership::factory()->admin()->for($this->client)->for(User::factory()->withTwoFactor())->create()->user;
    }

    private function member(bool $withTwoFactor = true): Membership
    {
        $user = $withTwoFactor ? User::factory()->withTwoFactor() : User::factory();

        return Membership::factory()->for($this->client)->for($user->state(['name' => 'Aisha Patel']))->create(['role' => Role::Member]);
    }

    public function test_an_administrator_requires_two_factor_for_everyone_and_can_stop(): void
    {
        $this->actingAs($this->admin)
            ->put(route('client.members.two-factor.update', $this->client), ['requires_two_factor' => '1'])
            ->assertRedirect(route('client.members.index', $this->client));
        $this->assertTrue($this->client->fresh()->requires_two_factor);

        $this->put(route('client.members.two-factor.update', $this->client), ['requires_two_factor' => '0']);
        $this->assertFalse($this->client->fresh()->requires_two_factor);
    }

    public function test_members_cannot_change_the_requirement(): void
    {
        $member = $this->member();

        $this->actingAs($member->user)
            ->put(route('client.members.two-factor.update', $this->client), ['requires_two_factor' => '1'])
            ->assertForbidden();

        $this->assertFalse($this->client->fresh()->requires_two_factor);
    }

    public function test_the_members_page_shows_each_members_two_factor_and_the_setting(): void
    {
        $this->member(withTwoFactor: false);

        $this->actingAs($this->admin)->get(route('client.members.index', $this->client))
            ->assertOk()
            ->assertSee('2FA on')
            ->assertSee('2FA off')
            ->assertSee('Require two-factor authentication for everyone in Acme Design');
    }

    public function test_an_administrator_resets_a_members_two_factor(): void
    {
        Mail::fake();
        $member = $this->member();
        DB::table('sessions')->insert(['id' => 'member-device', 'user_id' => $member->user_id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($this->admin)->get(route('client.members.index', $this->client))->assertSee('Reset 2FA');

        $this->delete(route('client.members.two-factor.destroy', [$this->client, $member]))
            ->assertRedirect(route('client.members.index', $this->client))
            ->assertSessionHas('status', 'Reset two-factor authentication for Aisha Patel and signed them out. They can set it up again from their Account page.');

        $user = $member->user->fresh();
        $this->assertFalse($user->hasTwoFactorEnabled());
        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_recovery_codes);
        $this->assertDatabaseMissing('sessions', ['id' => 'member-device']);
        Mail::assertQueued(TwoFactorResetMail::class, fn (TwoFactorResetMail $mail): bool => $mail->hasTo($user->email));
    }

    public function test_after_a_reset_a_member_of_a_client_that_requires_it_must_set_it_up_again(): void
    {
        Mail::fake();
        $this->client->forceFill(['requires_two_factor' => true])->save();
        $member = $this->member();

        $this->actingAs($this->admin)
            ->delete(route('client.members.two-factor.destroy', [$this->client, $member]))
            ->assertSessionHas('status', 'Reset two-factor authentication for Aisha Patel and signed them out. They will set it up again when they next sign in.');

        $this->assertTrue($member->user->fresh()->mustUseTwoFactor());
        $this->assertFalse($member->user->fresh()->hasTwoFactorEnabled());
    }

    public function test_another_administrator_can_be_reset(): void
    {
        Mail::fake();
        $otherAdmin = Membership::factory()->admin()->for($this->client)->for(User::factory()->withTwoFactor())->create();

        $this->actingAs($this->admin)
            ->delete(route('client.members.two-factor.destroy', [$this->client, $otherAdmin]))
            ->assertRedirect();

        $this->assertFalse($otherAdmin->user->fresh()->hasTwoFactorEnabled());
    }

    public function test_an_administrator_cannot_reset_their_own(): void
    {
        $own = $this->client->memberships()->where('user_id', $this->admin->id)->sole();

        $this->actingAs($this->admin)
            ->delete(route('client.members.two-factor.destroy', [$this->client, $own]))
            ->assertForbidden();

        $this->assertTrue($this->admin->fresh()->hasTwoFactorEnabled());
    }

    public function test_an_administrator_cannot_reset_someone_who_also_belongs_to_another_client(): void
    {
        $member = $this->member();
        Membership::factory()->for($member->user)->create(['role' => Role::Member]);

        $this->actingAs($this->admin)->get(route('client.members.index', $this->client))->assertDontSee('Reset 2FA');

        $this->delete(route('client.members.two-factor.destroy', [$this->client, $member]))->assertForbidden();

        $this->assertTrue($member->user->fresh()->hasTwoFactorEnabled());
    }

    public function test_an_administrator_cannot_reset_a_platform_administrator(): void
    {
        $platformAdmin = Membership::factory()->for($this->client)->for(User::factory()->platformAdmin()->withTwoFactor())->create(['role' => Role::Member]);

        $this->actingAs($this->admin)
            ->delete(route('client.members.two-factor.destroy', [$this->client, $platformAdmin]))
            ->assertForbidden();

        $this->assertTrue($platformAdmin->user->fresh()->hasTwoFactorEnabled());
    }

    public function test_a_platform_administrator_can_reset_someone_in_several_clients(): void
    {
        Mail::fake();
        $member = $this->member();
        Membership::factory()->for($member->user)->create(['role' => Role::Member]);

        $this->actingAs(User::factory()->platformAdmin()->withTwoFactor()->create())
            ->delete(route('client.members.two-factor.destroy', [$this->client, $member]))
            ->assertRedirect(route('client.members.index', $this->client));

        $this->assertFalse($member->user->fresh()->hasTwoFactorEnabled());
    }

    public function test_members_cannot_reset_anyone(): void
    {
        $member = $this->member();
        $other = $this->member();

        $this->actingAs($member->user)
            ->delete(route('client.members.two-factor.destroy', [$this->client, $other]))
            ->assertForbidden();

        $this->assertTrue($other->user->fresh()->hasTwoFactorEnabled());
    }

    public function test_another_clients_membership_cannot_be_reset_through_this_client(): void
    {
        $elsewhere = Membership::factory()->for(User::factory()->withTwoFactor())->create(['role' => Role::Member]);

        $this->actingAs($this->admin)
            ->delete(route('client.members.two-factor.destroy', [$this->client, $elsewhere]))
            ->assertNotFound();

        $this->assertTrue($elsewhere->user->fresh()->hasTwoFactorEnabled());
    }

    public function test_the_reset_email_says_who_reset_it_and_what_happens_next(): void
    {
        $this->client->forceFill(['requires_two_factor' => true])->save();
        $member = $this->member();

        (new TwoFactorResetMail($member->user, $this->admin, $this->client))
            ->assertHasSubject('Your two-factor authentication was reset on '.config('app.name'))
            ->assertSeeInText($this->admin->name.', an administrator in Acme Design, reset two-factor authentication')
            ->assertSeeInText("you'll be asked to set it up again");
    }
}

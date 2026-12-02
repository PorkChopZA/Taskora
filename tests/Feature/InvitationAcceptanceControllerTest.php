<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Board;
use App\Models\Client;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InvitationAcceptanceControllerTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'a-test-token-that-is-long-enough-to-look-real-0123456789abcdef';

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->create(['name' => 'Acme Design', 'slug' => 'acme']);
    }

    private function invitation(string $email = 'aisha@example.com', Role $role = Role::Member): Invitation
    {
        return Invitation::factory()->for($this->client)->withToken(self::TOKEN)->create(['email' => $email, 'role' => $role]);
    }

    public function test_someone_new_sees_the_create_account_form(): void
    {
        $this->invitation();

        $this->get(route('invitations.show', self::TOKEN))
            ->assertOk()
            ->assertSee('Join Acme Design')
            ->assertSee('aisha@example.com')
            ->assertSee('Create account and join');
    }

    public function test_someone_new_creates_an_account_joins_and_is_signed_in(): void
    {
        $invitation = $this->invitation();

        $this->post(route('invitations.accept', self::TOKEN), [
            'name' => 'Aisha Patel',
            'password' => 'a-good-password',
            'password_confirmation' => 'a-good-password',
        ])->assertRedirect(route('client.home', $this->client))->assertSessionHas('status', 'Welcome to Acme Design.');

        $user = User::where('email', 'aisha@example.com')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('Aisha Patel', $user->name);
        $this->assertTrue(Hash::check('a-good-password', $user->password));
        $this->assertFalse($user->is_platform_admin);
        $this->assertSame(Role::Member, $user->roleIn($this->client));
        $this->assertNotNull($invitation->fresh()->accepted_at);
    }

    public function test_the_new_account_form_validates_name_and_password(): void
    {
        $this->invitation();

        $this->post(route('invitations.accept', self::TOKEN), ['name' => '', 'password' => 'short', 'password_confirmation' => 'different'])
            ->assertSessionHasErrors(['name', 'password']);

        $this->assertSame(0, User::where('email', 'aisha@example.com')->count());
        $this->assertGuest();
    }

    public function test_an_administrator_invitation_makes_the_new_user_an_administrator(): void
    {
        $this->invitation(role: Role::Admin);

        $this->post(route('invitations.accept', self::TOKEN), ['name' => 'Aisha Patel', 'password' => 'a-good-password', 'password_confirmation' => 'a-good-password']);

        $this->assertSame(Role::Admin, User::where('email', 'aisha@example.com')->sole()->roleIn($this->client));
    }

    public function test_a_guest_with_an_existing_account_is_asked_to_sign_in_and_returns_to_the_invitation(): void
    {
        $user = User::factory()->create(['email' => 'Aisha@Example.com']);
        $this->invitation();

        $this->get(route('invitations.show', self::TOKEN))->assertOk()->assertSee('Sign in to accept');

        $this->post(route('login.store'), ['email' => 'Aisha@Example.com', 'password' => 'password'])
            ->assertRedirect(route('invitations.show', self::TOKEN));
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_guest_posting_for_an_existing_account_is_sent_to_sign_in_without_creating_anything(): void
    {
        User::factory()->create(['email' => 'aisha@example.com']);
        $invitation = $this->invitation();

        $this->post(route('invitations.accept', self::TOKEN), ['name' => 'Someone Else', 'password' => 'a-good-password', 'password_confirmation' => 'a-good-password'])
            ->assertRedirect(route('login'));

        $this->assertSame(1, User::where('email', 'aisha@example.com')->count());
        $this->assertTrue($invitation->fresh()->isOpen());
    }

    public function test_a_signed_in_user_accepts_their_own_invitation(): void
    {
        $user = User::factory()->create(['email' => 'aisha@example.com']);
        $this->invitation();

        $this->actingAs($user)->get(route('invitations.show', self::TOKEN))->assertSee('Accept and open Acme Design');
        $this->actingAs($user)->post(route('invitations.accept', self::TOKEN))->assertRedirect(route('client.home', $this->client));

        $this->assertSame(Role::Member, $user->roleIn($this->client));
    }

    public function test_a_signed_in_user_cannot_accept_someone_elses_invitation(): void
    {
        $user = User::factory()->create(['email' => 'lerato@example.com']);
        $invitation = $this->invitation('aisha@example.com');

        $this->actingAs($user)->get(route('invitations.show', self::TOKEN))->assertSee('but this invitation is for aisha@example.com');
        $this->actingAs($user)->post(route('invitations.accept', self::TOKEN))->assertRedirect(route('invitations.show', self::TOKEN));

        $this->assertNull($user->roleIn($this->client));
        $this->assertTrue($invitation->fresh()->isOpen());
    }

    public function test_an_administrator_invitation_promotes_an_existing_member(): void
    {
        $membership = Membership::factory()->for($this->client)->for(User::factory()->state(['email' => 'aisha@example.com']))->create();
        $this->invitation(role: Role::Admin);

        $this->actingAs($membership->user)->post(route('invitations.accept', self::TOKEN));

        $this->assertSame(Role::Admin, $membership->fresh()->role);
        $this->assertSame(1, Membership::count());
    }

    public function test_a_member_invitation_never_demotes_an_existing_administrator(): void
    {
        $membership = Membership::factory()->admin()->for($this->client)->for(User::factory()->state(['email' => 'aisha@example.com']))->create();
        $this->invitation(role: Role::Member);

        $this->actingAs($membership->user)->post(route('invitations.accept', self::TOKEN));

        $this->assertSame(Role::Admin, $membership->fresh()->role);
    }

    public function test_the_link_works_only_once(): void
    {
        $user = User::factory()->create(['email' => 'aisha@example.com']);
        $this->invitation();

        $this->actingAs($user)->post(route('invitations.accept', self::TOKEN))->assertRedirect();
        $this->actingAs($user)->post(route('invitations.accept', self::TOKEN))->assertNotFound()->assertSee('This invitation is no longer valid');
        $this->actingAs($user)->get(route('invitations.show', self::TOKEN))->assertNotFound();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function closedStates(): array
    {
        return ['expired' => ['expired'], 'revoked' => ['revoked'], 'accepted' => ['accepted']];
    }

    #[DataProvider('closedStates')]
    public function test_a_closed_invitation_shows_the_no_longer_valid_page_and_creates_nothing(string $state): void
    {
        Invitation::factory()->for($this->client)->withToken(self::TOKEN)->{$state}()->create(['email' => 'aisha@example.com']);

        $this->get(route('invitations.show', self::TOKEN))->assertNotFound()->assertSee('This invitation is no longer valid');
        $this->post(route('invitations.accept', self::TOKEN), ['name' => 'Aisha', 'password' => 'a-good-password', 'password_confirmation' => 'a-good-password'])
            ->assertNotFound();

        $this->assertSame(0, User::where('email', 'aisha@example.com')->count());
    }

    public function test_an_unknown_token_shows_the_same_page(): void
    {
        $this->get(route('invitations.show', 'nonsense'))->assertNotFound()->assertSee('This invitation is no longer valid');
    }

    public function test_an_invitation_to_a_suspended_or_deleted_client_cannot_be_used(): void
    {
        $this->invitation();
        $this->client->forceFill(['suspended_at' => now()])->save();

        $this->get(route('invitations.show', self::TOKEN))->assertNotFound();

        $this->client->forceFill(['suspended_at' => null])->save();
        $this->client->delete();

        $this->get(route('invitations.show', self::TOKEN))->assertNotFound();
    }

    public function test_accepting_is_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->post(route('invitations.accept', 'nonsense'));
        }

        $this->post(route('invitations.accept', 'nonsense'))->assertTooManyRequests();
    }

    public function test_accepting_gives_access_to_the_invitations_boards(): void
    {
        $website = Board::factory()->for($this->client)->create();
        $payroll = Board::factory()->for($this->client)->create();
        $this->invitation()->boards()->attach($website->id, ['client_id' => $this->client->id]);

        $this->post(route('invitations.accept', self::TOKEN), [
            'name' => 'Aisha Patel',
            'password' => 'a-good-password',
            'password_confirmation' => 'a-good-password',
        ])->assertRedirect();

        $user = User::where('email', 'aisha@example.com')->sole();
        $this->assertTrue($website->hasMember($user));
        $this->assertFalse($payroll->hasMember($user));
    }
}

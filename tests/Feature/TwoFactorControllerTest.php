<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Membership;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_sets_up_two_factor_with_their_password_and_a_code_from_the_app(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('account.two-factor.show'))->assertOk()->assertSee('data-two-factor-status="off"', false);

        $this->post(route('account.two-factor.store'), ['current_password' => 'password'])
            ->assertRedirect(route('account.two-factor.show'));

        $user->refresh();
        $this->assertNotNull($user->two_factor_secret);
        $this->assertFalse($user->hasTwoFactorEnabled());

        $this->get(route('account.two-factor.show'))
            ->assertSee('data-two-factor-status="setting-up"', false)
            ->assertSee('<svg', false)
            ->assertSee(trim(chunk_split($user->two_factor_secret, 4, ' ')));

        $response = $this->put(route('account.two-factor.confirm'), ['code' => app(Google2FA::class)->getCurrentOtp($user->two_factor_secret)])
            ->assertRedirect(route('account.two-factor.show'))
            ->assertSessionHas('status', 'Two-factor authentication is on. Save your recovery codes somewhere safe.');

        $codes = $response->getSession()->get('two_factor_recovery_codes');
        $this->assertCount(8, $codes);
        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());
        $this->assertNotContains($codes[0], $user->fresh()->two_factor_recovery_codes, 'Only hashes are stored.');

        $this->get(route('account.two-factor.show'))->assertSee($codes[0])->assertSee('data-two-factor-status="on"', false);
        $this->get(route('account.two-factor.show'))->assertDontSee($codes[0]);
    }

    public function test_setup_needs_the_right_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('account.two-factor.store'), ['current_password' => 'wrong'])
            ->assertSessionHasErrors(['current_password' => 'That is not your password.']);

        $this->assertNull($user->fresh()->two_factor_secret);
    }

    public function test_a_wrong_code_does_not_turn_it_on(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('account.two-factor.store'), ['current_password' => 'password']);

        $this->put(route('account.two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');

        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_an_unfinished_setup_can_be_cancelled(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('account.two-factor.store'), ['current_password' => 'password']);

        $this->delete(route('account.two-factor.destroy'))->assertSessionHas('status', 'Setup cancelled.');

        $this->assertNull($user->fresh()->two_factor_secret);
    }

    public function test_new_recovery_codes_replace_the_old_ones(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $response = $this->actingAs($user)->post(route('account.two-factor.recovery-codes'), ['current_password' => 'password'])
            ->assertRedirect(route('account.two-factor.show'));

        $this->assertCount(8, $response->getSession()->get('two_factor_recovery_codes'));
        $this->assertNotContains(hash('sha256', UserFactory::RECOVERY_CODE), $user->fresh()->two_factor_recovery_codes);
    }

    public function test_new_recovery_codes_need_the_password(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->actingAs($user)->post(route('account.two-factor.recovery-codes'), ['current_password' => 'wrong'])
            ->assertSessionHasErrorsIn('recoveryCodes', 'current_password');

        $this->assertContains(hash('sha256', UserFactory::RECOVERY_CODE), $user->fresh()->two_factor_recovery_codes);
    }

    public function test_a_user_who_does_not_need_it_turns_it_off_and_other_sessions_end(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($user)->delete(route('account.two-factor.destroy'), ['current_password' => 'password'])
            ->assertSessionHas('status', 'Two-factor authentication is off. Other devices have been signed out.');

        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
        $this->assertNull($user->fresh()->two_factor_secret);
        $this->assertDatabaseMissing('sessions', ['id' => 'other-device']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_turning_it_off_needs_the_password(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->actingAs($user)->delete(route('account.two-factor.destroy'), ['current_password' => 'wrong'])
            ->assertSessionHasErrorsIn('disable', 'current_password');

        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_a_client_administrator_cannot_turn_it_off(): void
    {
        $membership = Membership::factory()->admin()->for(User::factory()->withTwoFactor())->create();

        $this->actingAs($membership->user)
            ->get(route('account.two-factor.show'))
            ->assertSee("You can't turn off two-factor authentication", false);

        $this->delete(route('account.two-factor.destroy'), ['current_password' => 'password'])
            ->assertSessionHasErrorsIn('disable', ['current_password' => 'You must keep two-factor authentication on: your role or your organisation requires it.']);

        $this->assertTrue($membership->user->fresh()->hasTwoFactorEnabled());
    }

    public function test_a_platform_administrator_cannot_turn_it_off(): void
    {
        $admin = User::factory()->platformAdmin()->withTwoFactor()->create();

        $this->actingAs($admin)->delete(route('account.two-factor.destroy'), ['current_password' => 'password'])
            ->assertSessionHasErrorsIn('disable', 'current_password');

        $this->assertTrue($admin->fresh()->hasTwoFactorEnabled());
    }

    public function test_a_member_of_a_client_that_requires_it_cannot_turn_it_off(): void
    {
        $membership = Membership::factory()->for(User::factory()->withTwoFactor())->create(['role' => Role::Member]);
        $membership->client->forceFill(['requires_two_factor' => true])->save();

        $this->actingAs($membership->user)->delete(route('account.two-factor.destroy'), ['current_password' => 'password'])
            ->assertSessionHasErrorsIn('disable', 'current_password');

        $this->assertTrue($membership->user->fresh()->hasTwoFactorEnabled());
    }

    public function test_the_account_page_shows_whether_it_is_on(): void
    {
        $this->actingAs(User::factory()->create())->get(route('account.edit'))
            ->assertSee('Two-factor authentication')->assertSee('Set up');

        $this->actingAs(User::factory()->withTwoFactor()->create())->get(route('account.edit'))
            ->assertSee('Manage');
    }

    public function test_guests_cannot_set_it_up(): void
    {
        $this->get(route('account.two-factor.show'))->assertRedirect(route('login'));
        $this->post(route('account.two-factor.store'), ['current_password' => 'password'])->assertRedirect(route('login'));
    }
}

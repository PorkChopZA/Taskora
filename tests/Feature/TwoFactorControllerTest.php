<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Membership;
use App\Models\User;
use App\Support\TwoFactor;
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

    public function test_a_user_who_does_not_need_it_clears_it_with_a_code_and_other_sessions_end(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($user)->delete(route('account.two-factor.destroy'), ['current_password' => 'password', 'two_factor_code' => $this->currentCode()])
            ->assertRedirect(route('account.two-factor.show'))
            ->assertSessionHas('status', 'Two-factor authentication is cleared and other devices have been signed out. You can set it up again at any time.');

        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
        $this->assertNull($user->fresh()->two_factor_secret);
        $this->assertDatabaseMissing('sessions', ['id' => 'other-device']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_recovery_code_can_be_used_to_clear_it(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->actingAs($user)->delete(route('account.two-factor.destroy'), ['current_password' => 'password', 'two_factor_code' => UserFactory::RECOVERY_CODE])
            ->assertSessionHasNoErrors();

        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_clearing_it_needs_the_password(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->actingAs($user)->delete(route('account.two-factor.destroy'), ['current_password' => 'wrong', 'two_factor_code' => UserFactory::RECOVERY_CODE])
            ->assertSessionHasErrorsIn('clear', 'current_password');

        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());
        $this->assertContains(hash('sha256', UserFactory::RECOVERY_CODE), $user->fresh()->two_factor_recovery_codes, 'A wrong password does not use up the recovery code.');
    }

    public function test_clearing_it_needs_a_code(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->actingAs($user)->delete(route('account.two-factor.destroy'), ['current_password' => 'password'])
            ->assertSessionHasErrorsIn('clear', 'two_factor_code');

        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_a_wrong_code_or_recovery_code_does_not_clear_it(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->actingAs($user);

        $this->delete(route('account.two-factor.destroy'), ['current_password' => 'password', 'two_factor_code' => '000000'])
            ->assertSessionHasErrorsIn('clear', ['two_factor_code' => 'That code is not right. Wait for a new one and try again.']);

        $this->delete(route('account.two-factor.destroy'), ['current_password' => 'password', 'two_factor_code' => 'wrong-codes'])
            ->assertSessionHasErrorsIn('clear', ['two_factor_code' => 'That recovery code is not right, or has been used.']);

        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_a_code_already_used_cannot_clear_it(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $code = $this->currentCode();
        $this->assertTrue(app(TwoFactor::class)->verifyCode($user, $code));

        $this->actingAs($user)->delete(route('account.two-factor.destroy'), ['current_password' => 'password', 'two_factor_code' => $code])
            ->assertSessionHasErrorsIn('clear', 'two_factor_code');

        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_a_client_administrator_clears_it_and_goes_straight_into_setting_up_a_new_app(): void
    {
        $membership = Membership::factory()->admin()->for(User::factory()->withTwoFactor())->create();
        $user = $membership->user;

        $this->actingAs($user)->get(route('account.two-factor.show'))
            ->assertSee('data-two-factor-clear', false)
            ->assertSee("you'll set up your app again straight away", false);

        $this->delete(route('account.two-factor.destroy'), ['current_password' => 'password', 'two_factor_code' => $this->currentCode()])
            ->assertRedirect(route('account.two-factor.show'))
            ->assertSessionHas('status', 'Two-factor authentication is cleared and other devices have been signed out. Your role or your organisation requires it, so set up your authenticator app again to continue.');

        $user->refresh();
        $this->assertFalse($user->hasTwoFactorEnabled());
        $this->assertNotNull($user->two_factor_secret);
        $this->assertNotSame(UserFactory::TWO_FACTOR_SECRET, $user->two_factor_secret, 'A new secret for the new app.');

        $this->get(route('account.two-factor.show'))->assertSee('data-two-factor-status="setting-up"', false);

        $this->put(route('account.two-factor.confirm'), ['code' => app(Google2FA::class)->getCurrentOtp($user->two_factor_secret)])
            ->assertSessionHasNoErrors();

        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_a_platform_administrator_clears_it_and_goes_straight_into_setting_up_a_new_app(): void
    {
        $admin = User::factory()->platformAdmin()->withTwoFactor()->create();

        $this->actingAs($admin)->delete(route('account.two-factor.destroy'), ['current_password' => 'password', 'two_factor_code' => UserFactory::RECOVERY_CODE])
            ->assertSessionHasNoErrors();

        $this->assertFalse($admin->fresh()->hasTwoFactorEnabled());
        $this->assertNotNull($admin->fresh()->two_factor_secret);
    }

    public function test_a_member_of_a_client_that_requires_it_clears_it_and_goes_straight_into_setting_up_a_new_app(): void
    {
        $membership = Membership::factory()->for(User::factory()->withTwoFactor())->create(['role' => Role::Member]);
        $membership->client->forceFill(['requires_two_factor' => true])->save();

        $this->actingAs($membership->user)->delete(route('account.two-factor.destroy'), ['current_password' => 'password', 'two_factor_code' => UserFactory::RECOVERY_CODE])
            ->assertSessionHasNoErrors();

        $this->assertFalse($membership->user->fresh()->hasTwoFactorEnabled());
        $this->assertNotNull($membership->user->fresh()->two_factor_secret);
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

    private function currentCode(): string
    {
        return app(Google2FA::class)->getCurrentOtp(UserFactory::TWO_FACTOR_SECRET);
    }
}

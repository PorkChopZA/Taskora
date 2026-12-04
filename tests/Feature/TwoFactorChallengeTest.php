<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorChallengeTest extends TestCase
{
    use RefreshDatabase;

    private function currentCode(): string
    {
        return app(Google2FA::class)->getCurrentOtp(UserFactory::TWO_FACTOR_SECRET);
    }

    private function signInWithPassword(User $user, bool $remember = false): TestResponse
    {
        return $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password', 'remember' => $remember ? '1' : null]);
    }

    public function test_a_user_without_two_factor_is_signed_in_by_their_password(): void
    {
        $user = User::factory()->create();

        $this->signInWithPassword($user)->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_user_with_two_factor_is_asked_for_a_code_before_being_signed_in(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->signInWithPassword($user)->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();

        $this->get(route('two-factor.challenge'))->assertOk()->assertSee('Authentication code');

        $this->post(route('two-factor.challenge.store'), ['code' => $this->currentCode()])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_wrong_password_never_reaches_the_challenge(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');

        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
    }

    public function test_a_wrong_code_is_refused(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->signInWithPassword($user);

        $this->post(route('two-factor.challenge.store'), ['code' => '000000'])
            ->assertSessionHasErrors(['code' => 'That code is not right. Wait for a new one and try again.']);

        $this->assertGuest();
    }

    public function test_a_code_works_only_once(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $code = $this->currentCode();

        $this->signInWithPassword($user);
        $this->post(route('two-factor.challenge.store'), ['code' => $code])->assertRedirect(route('dashboard'));
        $this->post(route('logout'));

        $this->signInWithPassword($user);
        $this->post(route('two-factor.challenge.store'), ['code' => $code])->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_a_recovery_code_signs_in_once(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->signInWithPassword($user);
        $this->post(route('two-factor.challenge.store'), ['recovery_code' => strtoupper(UserFactory::RECOVERY_CODE)])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status', 'You signed in with a recovery code. You have 0 left; make new ones on your Account page.');
        $this->assertAuthenticatedAs($user);
        $this->post(route('logout'));

        $this->signInWithPassword($user);
        $this->post(route('two-factor.challenge.store'), ['recovery_code' => UserFactory::RECOVERY_CODE])
            ->assertSessionHasErrors(['recovery_code' => 'That recovery code is not right, or has been used.']);
        $this->assertGuest();
    }

    public function test_wrong_codes_are_rate_limited(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->signInWithPassword($user);

        foreach (range(1, 5) as $attempt) {
            $this->post(route('two-factor.challenge.store'), ['code' => '000000']);
        }

        $this->post(route('two-factor.challenge.store'), ['code' => $this->currentCode()])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_the_pending_sign_in_expires_after_five_minutes(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->signInWithPassword($user);

        $this->travel(6)->minutes();

        $this->post(route('two-factor.challenge.store'), ['code' => $this->currentCode()])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'Your sign-in timed out. Sign in again.']);

        $this->assertGuest();
    }

    public function test_remember_me_is_kept_through_the_challenge(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->signInWithPassword($user, remember: true);
        $this->post(route('two-factor.challenge.store'), ['code' => $this->currentCode()])
            ->assertCookie(Auth::guard('web')->getRecallerName());

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_signed_in_user_cannot_open_the_challenge(): void
    {
        $this->actingAs(User::factory()->withTwoFactor()->create())
            ->get(route('two-factor.challenge'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_a_password_reset_asks_for_the_code_instead_of_signing_in(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $token = Password::createToken($user);

        $this->post(route('password.store'), ['token' => $token, 'email' => $user->email, 'password' => 'a-brand-new-password', 'password_confirmation' => 'a-brand-new-password'])
            ->assertRedirect(route('two-factor.challenge'));

        $this->assertGuest();

        $this->post(route('two-factor.challenge.store'), ['code' => $this->currentCode()])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }
}

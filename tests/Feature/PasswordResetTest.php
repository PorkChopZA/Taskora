<?php

namespace Tests\Feature;

use App\Http\Controllers\PasswordResetLinkController;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_sign_in_page_links_to_forgot_password(): void
    {
        $this->get(route('login'))->assertSee('href="'.route('password.request').'"', false);
        $this->get(route('password.request'))->assertOk()->assertSee('Email me a reset link');
    }

    public function test_a_reset_link_is_emailed_to_an_existing_account(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'aisha@example.com']);

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => '  Aisha@Example.com '])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status', PasswordResetLinkController::SENT_MESSAGE);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            $url = $notification->toMail($user)->actionUrl;

            return str_starts_with($url, route('password.reset', $notification->token)) && str_contains($url, 'email=aisha%40example.com');
        });
    }

    public function test_an_unknown_email_gets_the_same_answer_and_no_email(): void
    {
        Notification::fake();

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'nobody@example.com'])
            ->assertSessionHas('status', PasswordResetLinkController::SENT_MESSAGE)
            ->assertSessionHasNoErrors();

        Notification::assertNothingSent();
    }

    public function test_asking_again_straight_away_gets_the_same_answer_without_a_second_email(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'aisha@example.com']);

        $this->post(route('password.email'), ['email' => 'aisha@example.com']);
        $this->post(route('password.email'), ['email' => 'aisha@example.com'])
            ->assertSessionHas('status', PasswordResetLinkController::SENT_MESSAGE)
            ->assertSessionHasNoErrors();

        Notification::assertSentToTimes($user, ResetPassword::class, 1);
    }

    public function test_requests_are_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this->post(route('password.email'), ['email' => "someone{$attempt}@example.com"]);
        }

        $this->post(route('password.email'), ['email' => 'last@example.com'])->assertTooManyRequests();
    }

    public function test_the_reset_form_shows_the_email_from_the_link(): void
    {
        $this->get(route('password.reset', ['token' => 'abc', 'email' => 'aisha@example.com']))
            ->assertOk()
            ->assertSee('value="aisha@example.com"', false)
            ->assertSee('value="abc"', false);
    }

    public function test_a_valid_link_changes_the_password_signs_in_and_ends_other_sessions(): void
    {
        $user = User::factory()->create(['email' => 'aisha@example.com']);
        $oldRememberToken = $user->remember_token;
        DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $token = Password::createToken($user);

        $this->post(route('password.store'), [
            'token' => $token,
            'email' => 'Aisha@example.com',
            'password' => 'a-brand-new-password',
            'password_confirmation' => 'a-brand-new-password',
        ])->assertRedirect(route('dashboard'))->assertSessionHas('status', 'Your password has been changed.');

        $user->refresh();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('a-brand-new-password', $user->password));
        $this->assertNotSame($oldRememberToken, $user->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'other-device']);
    }

    public function test_a_link_works_only_once(): void
    {
        $user = User::factory()->create(['email' => 'aisha@example.com']);
        $token = Password::createToken($user);
        $data = ['token' => $token, 'email' => 'aisha@example.com', 'password' => 'a-brand-new-password', 'password_confirmation' => 'a-brand-new-password'];

        $this->post(route('password.store'), $data);
        auth()->logout();

        $this->from(route('password.reset', $token))
            ->post(route('password.store'), [...$data, 'password' => 'another-password', 'password_confirmation' => 'another-password'])
            ->assertSessionHasErrors(['email' => 'This reset link is invalid or has expired. Ask for a new one.']);

        $this->assertTrue(Hash::check('a-brand-new-password', $user->fresh()->password));
    }

    public function test_an_expired_link_is_refused(): void
    {
        $user = User::factory()->create(['email' => 'aisha@example.com']);
        $token = Password::createToken($user);
        $this->travel(61)->minutes();

        $this->post(route('password.store'), ['token' => $token, 'email' => 'aisha@example.com', 'password' => 'a-brand-new-password', 'password_confirmation' => 'a-brand-new-password'])
            ->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
        $this->assertGuest();
    }

    public function test_a_link_for_another_email_is_refused(): void
    {
        $user = User::factory()->create(['email' => 'aisha@example.com']);
        User::factory()->create(['email' => 'lerato@example.com']);
        $token = Password::createToken($user);

        $this->post(route('password.store'), ['token' => $token, 'email' => 'lerato@example.com', 'password' => 'a-brand-new-password', 'password_confirmation' => 'a-brand-new-password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_the_new_password_is_validated(): void
    {
        $user = User::factory()->create();

        $this->post(route('password.store'), ['token' => Password::createToken($user), 'email' => $user->email, 'password' => 'short', 'password_confirmation' => 'other'])
            ->assertSessionHasErrors('password');
    }

    public function test_signed_in_users_are_sent_to_the_dashboard(): void
    {
        $this->actingAs(User::factory()->create())->get(route('password.request'))->assertRedirect(route('dashboard'));
    }
}

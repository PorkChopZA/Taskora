<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountPasswordControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_changes_their_password_and_other_sessions_end(): void
    {
        $user = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($user)
            ->put(route('account.password.update'), ['current_password' => 'password', 'password' => 'a-brand-new-password', 'password_confirmation' => 'a-brand-new-password'])
            ->assertRedirect(route('account.edit'))
            ->assertSessionHas('status', 'Your password has been changed. Other devices have been signed out.');

        $this->assertTrue(Hash::check('a-brand-new-password', $user->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'other-device']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_current_password_must_be_right(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('account.password.update'), ['current_password' => 'wrong', 'password' => 'a-brand-new-password', 'password_confirmation' => 'a-brand-new-password'])
            ->assertSessionHasErrors(['current_password' => 'That is not your current password.']);

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_the_new_password_must_be_confirmed_long_enough_and_different(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('account.password.update'), ['current_password' => 'password', 'password' => 'short', 'password_confirmation' => 'other'])
            ->assertSessionHasErrors('password');
        $this->actingAs($user)->put(route('account.password.update'), ['current_password' => 'password', 'password' => 'password', 'password_confirmation' => 'password'])
            ->assertSessionHasErrors(['password' => 'Choose a password different from your current one.']);
    }

    public function test_guests_cannot_change_a_password(): void
    {
        $this->put(route('account.password.update'), ['current_password' => 'x', 'password' => 'y', 'password_confirmation' => 'y'])
            ->assertRedirect(route('login'));
    }
}

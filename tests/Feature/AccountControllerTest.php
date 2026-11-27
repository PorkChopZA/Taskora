<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_sign_in(): void
    {
        $this->get(route('account.edit'))->assertRedirect(route('login'));
    }

    public function test_the_account_page_shows_the_users_details_and_time_zone(): void
    {
        $user = User::factory()->create(['name' => 'Aisha Patel', 'timezone' => 'Europe/London']);

        $this->actingAs($user)->get(route('account.edit'))
            ->assertOk()
            ->assertSee('value="Aisha Patel"', false)
            ->assertSee('<option value="Europe/London" selected>', false)
            ->assertSee('<option value="Africa/Johannesburg"', false);
    }

    public function test_the_sidebar_links_to_the_account_page(): void
    {
        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertSee('href="'.route('account.edit').'"', false);
    }

    public function test_new_users_default_to_johannesburg(): void
    {
        $this->assertSame('Africa/Johannesburg', User::factory()->create()->timezone);
    }

    public function test_a_user_changes_their_name_and_time_zone(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('account.update'), ['name' => '  Aisha   Patel ', 'timezone' => 'America/New_York'])
            ->assertRedirect(route('account.edit'))
            ->assertSessionHas('status', 'Saved your details.');

        $user->refresh();
        $this->assertSame('Aisha Patel', $user->name);
        $this->assertSame('America/New_York', $user->timezone);
    }

    public function test_an_unknown_time_zone_and_an_empty_name_are_refused(): void
    {
        $user = User::factory()->create(['name' => 'Aisha']);

        $this->actingAs($user)->put(route('account.update'), ['name' => '', 'timezone' => 'Mars/Olympus'])
            ->assertSessionHasErrors(['name', 'timezone' => 'Choose a time zone from the list.']);

        $this->assertSame('Aisha', $user->fresh()->name);
    }

    public function test_the_email_and_platform_admin_flag_cannot_be_changed_here(): void
    {
        $user = User::factory()->create(['email' => 'aisha@example.com']);

        $this->actingAs($user)->put(route('account.update'), [
            'name' => 'Aisha',
            'timezone' => 'UTC',
            'email' => 'evil@example.com',
            'is_platform_admin' => true,
        ]);

        $user->refresh();
        $this->assertSame('aisha@example.com', $user->email);
        $this->assertFalse($user->is_platform_admin);
    }
}

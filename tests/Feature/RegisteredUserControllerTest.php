<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Client;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RegisteredUserControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function form(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Aisha Patel',
            'email' => 'aisha@example.com',
            'organisation' => 'Patel Design Studio',
            'password' => 'a-long-password',
            'password_confirmation' => 'a-long-password',
        ], $overrides);
    }

    public function test_guests_see_the_sign_up_form(): void
    {
        $response = $this->get(route('register'));

        $response->assertOk();
        $response->assertSee('action="'.route('register.store').'"', false);
        $response->assertSee('name="organisation"', false);
        $response->assertSee('data-showcase="register"', false);
        $response->assertSee('href="'.route('login').'"', false);
    }

    public function test_signed_in_users_are_sent_to_the_dashboard(): void
    {
        $this->actingAs(User::factory()->create())->get(route('register'))->assertRedirect(route('dashboard'));
    }

    public function test_signing_up_creates_the_account_and_a_free_client_it_administers(): void
    {
        $response = $this->post(route('register.store'), $this->form(['email' => ' Aisha@Example.com ']));

        $user = User::query()->where('email', 'aisha@example.com')->sole();
        $client = Client::query()->where('slug', 'patel-design-studio')->sole();

        $response->assertRedirect(route('client.home', $client));
        $this->assertAuthenticatedAs($user);
        $this->assertSame('Aisha Patel', $user->name);
        $this->assertTrue(Hash::check('a-long-password', $user->password));
        $this->assertSame('Patel Design Studio', $client->name);
        $this->assertSame($user->getKey(), $client->created_by);
        $this->assertSame(0, $client->subscriptions()->count());
        $this->assertSame(Role::Admin, Membership::query()->where('client_id', $client->getKey())->where('user_id', $user->getKey())->sole()->role);
    }

    public function test_the_new_client_home_page_opens_for_the_new_administrator(): void
    {
        $this->post(route('register.store'), $this->form())
            ->assertRedirect();

        $this->get(route('client.home', Client::query()->sole()))->assertOk();
    }

    public function test_a_taken_slug_gets_a_number_added(): void
    {
        Client::factory()->create(['slug' => 'patel-design-studio']);
        Client::factory()->create(['slug' => 'patel-design-studio-2'])->delete();

        $this->post(route('register.store'), $this->form());

        $this->assertTrue(Client::query()->where('slug', 'patel-design-studio-3')->exists());
    }

    public function test_reserved_short_and_numeric_names_still_get_a_usable_slug(): void
    {
        $this->assertSame('admin-2', Client::availableSlugFor('Admin'));
        $this->assertSame('team-ab', Client::availableSlugFor('AB'));
        $this->assertSame('team-2024', Client::availableSlugFor('2024'));
        $this->assertSame('team', Client::availableSlugFor('!!!'));
    }

    public function test_an_email_that_already_has_an_account_is_refused(): void
    {
        User::factory()->create(['email' => 'aisha@example.com']);

        $response = $this->from(route('register'))->post(route('register.store'), $this->form(['email' => 'AISHA@example.com']));

        $response->assertRedirect(route('register'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSame(0, Client::query()->count());
    }

    public function test_required_fields_and_password_confirmation_are_checked(): void
    {
        $response = $this->post(route('register.store'), [
            'password' => 'a-long-password',
            'password_confirmation' => 'something-else',
        ]);

        $response->assertSessionHasErrors(['name', 'email', 'organisation', 'password']);
        $this->assertSame(0, User::query()->count());
    }

    public function test_sign_up_is_limited_to_five_attempts_an_hour(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post(route('register.store'), $this->form(['email' => "person{$attempt}@example.com"]));
            $this->post(route('logout'));
        }

        $this->post(route('register.store'), $this->form(['email' => 'person6@example.com']))->assertTooManyRequests();
    }
}

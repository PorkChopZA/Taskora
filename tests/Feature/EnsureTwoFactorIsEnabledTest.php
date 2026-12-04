<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Client;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnsureTwoFactorIsEnabledTest extends TestCase
{
    use RefreshDatabase;

    protected bool $enforcesTwoFactor = true;

    private const MESSAGE = 'Set up two-factor authentication to continue: your role or your organisation requires it.';

    public function test_a_platform_administrator_without_it_is_sent_to_set_it_up(): void
    {
        $admin = User::factory()->platformAdmin()->create();

        $this->actingAs($admin)->get(route('admin.clients.index'))
            ->assertRedirect(route('account.two-factor.show'))
            ->assertSessionHas('status', self::MESSAGE);
    }

    public function test_a_client_administrator_without_it_is_sent_to_set_it_up(): void
    {
        $membership = Membership::factory()->admin()->create();

        $this->actingAs($membership->user)->get(route('client.home', $membership->client))
            ->assertRedirect(route('account.two-factor.show'));
        $this->get(route('dashboard'))->assertRedirect(route('account.two-factor.show'));
        $this->get(route('account.edit'))->assertRedirect(route('account.two-factor.show'));
    }

    public function test_a_member_of_a_client_that_requires_it_is_sent_to_set_it_up(): void
    {
        $client = Client::factory()->create();
        $client->forceFill(['requires_two_factor' => true])->save();
        $membership = Membership::factory()->for($client)->create(['role' => Role::Member]);

        $this->actingAs($membership->user)->get(route('client.home', $client))
            ->assertRedirect(route('account.two-factor.show'));
    }

    public function test_a_member_whose_clients_do_not_require_it_carries_on(): void
    {
        $membership = Membership::factory()->create(['role' => Role::Member]);

        $this->actingAs($membership->user)->get(route('client.home', $membership->client))->assertOk();
    }

    public function test_requiring_it_in_one_client_is_enough(): void
    {
        $user = User::factory()->create();
        Membership::factory()->for($user)->create(['role' => Role::Member]);
        $strict = Client::factory()->create();
        $strict->forceFill(['requires_two_factor' => true])->save();
        Membership::factory()->for($user)->for($strict)->create(['role' => Role::Member]);

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('account.two-factor.show'));
    }

    public function test_someone_who_has_it_on_carries_on(): void
    {
        $membership = Membership::factory()->admin()->for(User::factory()->withTwoFactor())->create();

        $this->actingAs($membership->user)->get(route('client.home', $membership->client))->assertOk();
    }

    public function test_setting_it_up_and_signing_out_stay_open(): void
    {
        $admin = User::factory()->platformAdmin()->create();

        $this->actingAs($admin)->get(route('account.two-factor.show'))->assertOk()->assertSee('Your role or your organisation requires it.');
        $this->post(route('account.two-factor.store'), ['current_password' => 'password'])->assertRedirect(route('account.two-factor.show'));
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_requests_from_the_page_scripts_get_a_json_refusal(): void
    {
        $membership = Membership::factory()->admin()->create();

        $this->actingAs($membership->user)
            ->getJson(route('client.incoming-cards', $membership->client))
            ->assertForbidden()
            ->assertJson(['message' => self::MESSAGE]);
    }

    public function test_guests_are_not_affected(): void
    {
        $this->get(route('login'))->assertOk();
    }
}

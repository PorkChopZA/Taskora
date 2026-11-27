<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_sign_in_page(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_someone_in_no_client_sees_how_to_get_invited(): void
    {
        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertOk()
            ->assertSee("You're not in any client yet", false)
            ->assertSee('Ask a client administrator to invite you.');
    }

    public function test_someone_in_exactly_one_client_goes_straight_to_it(): void
    {
        $membership = Membership::factory()->create();

        $this->actingAs($membership->user)->get(route('dashboard'))
            ->assertRedirect(route('client.home', $membership->client));
    }

    public function test_someone_in_several_clients_sees_them_by_name_with_their_role(): void
    {
        $user = User::factory()->create();
        Membership::factory()->for($user)->for(Client::factory()->create(['name' => 'Zebra Logistics']))->create();
        Membership::factory()->admin()->for($user)->for(Client::factory()->create(['name' => 'Acme Design', 'slug' => 'acme']))->create();

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSeeInOrder(['Acme Design', 'Administrator', 'Zebra Logistics', 'Member'])
            ->assertSee('href="'.route('client.home', 'acme').'"', false);
    }

    public function test_a_suspended_client_is_listed_but_not_linked(): void
    {
        $user = User::factory()->create();
        $suspended = Client::factory()->suspended()->create(['name' => 'Bayside Books', 'slug' => 'bayside']);
        Membership::factory()->for($user)->for($suspended)->create();
        Membership::factory()->for($user)->create();

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Bayside Books')
            ->assertSee('Suspended')
            ->assertDontSee('href="'.route('client.home', 'bayside').'"', false);
    }

    public function test_someone_whose_only_client_is_suspended_stays_on_the_list(): void
    {
        $membership = Membership::factory()->for(Client::factory()->suspended())->create();

        $this->actingAs($membership->user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Suspended');
    }

    public function test_deleted_clients_are_not_listed(): void
    {
        $user = User::factory()->create();
        $deleted = Client::factory()->create(['name' => 'Gone Ltd']);
        Membership::factory()->for($user)->for($deleted)->create();
        Membership::factory()->for($user)->create();
        $deleted->delete();

        $this->actingAs($user)->get(route('dashboard'))->assertDontSee('Gone Ltd');
    }

    public function test_platform_admins_are_not_redirected_and_can_manage_clients(): void
    {
        $admin = User::factory()->platformAdmin()->create();
        Membership::factory()->for($admin)->create();

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('href="'.route('admin.clients.index').'"', false);
    }
}

<?php

namespace Tests\Feature\Admin;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

class ClientSuspensionControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_admins_can_suspend_a_client(): void
    {
        Date::setTestNow('2026-11-27 10:00:00');
        $client = Client::factory()->create(['name' => 'Acme']);

        $this->actingAs(User::factory()->platformAdmin()->create())
            ->post(route('admin.clients.suspension.store', $client))
            ->assertRedirect(route('admin.clients.edit', $client))
            ->assertSessionHas('status', 'Suspended Acme.');

        $this->assertTrue($client->fresh()->suspended_at->equalTo('2026-11-27 10:00:00'));
    }

    public function test_suspending_an_already_suspended_client_keeps_the_original_time(): void
    {
        $client = Client::factory()->create(['suspended_at' => '2026-11-01 09:00:00']);

        $this->actingAs(User::factory()->platformAdmin()->create())
            ->post(route('admin.clients.suspension.store', $client));

        $this->assertTrue($client->fresh()->suspended_at->equalTo('2026-11-01 09:00:00'));
    }

    public function test_platform_admins_can_restore_a_suspended_client(): void
    {
        $client = Client::factory()->suspended()->create(['name' => 'Acme']);

        $this->actingAs(User::factory()->platformAdmin()->create())
            ->delete(route('admin.clients.suspension.destroy', $client))
            ->assertRedirect(route('admin.clients.edit', $client))
            ->assertSessionHas('status', 'Restored Acme.');

        $this->assertFalse($client->fresh()->isSuspended());
    }

    public function test_the_edit_page_offers_restore_for_a_suspended_client(): void
    {
        $client = Client::factory()->suspended()->create();

        $this->actingAs(User::factory()->platformAdmin()->create())
            ->get(route('admin.clients.edit', $client))
            ->assertSee('Restore client')
            ->assertDontSee('Suspend client');
    }

    public function test_users_who_are_not_platform_admins_cannot_suspend_or_restore(): void
    {
        $active = Client::factory()->create();
        $suspended = Client::factory()->suspended()->create();
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('admin.clients.suspension.store', $active))->assertForbidden();
        $this->actingAs($user)->delete(route('admin.clients.suspension.destroy', $suspended))->assertForbidden();

        $this->assertFalse($active->fresh()->isSuspended());
        $this->assertTrue($suspended->fresh()->isSuspended());
    }

    public function test_guests_are_redirected_to_sign_in(): void
    {
        $client = Client::factory()->create();

        $this->post(route('admin.clients.suspension.store', $client))->assertRedirect(route('login'));
        $this->assertFalse($client->fresh()->isSuspended());
    }
}

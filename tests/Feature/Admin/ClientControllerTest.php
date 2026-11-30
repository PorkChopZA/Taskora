<?php

namespace Tests\Feature\Admin;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ClientControllerTest extends TestCase
{
    use RefreshDatabase;

    private function platformAdmin(): User
    {
        return User::factory()->platformAdmin()->create();
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function clientRoutes(): array
    {
        return [
            'index' => ['get', 'admin.clients.index', false],
            'create' => ['get', 'admin.clients.create', false],
            'store' => ['post', 'admin.clients.store', false],
            'edit' => ['get', 'admin.clients.edit', true],
            'update' => ['put', 'admin.clients.update', true],
        ];
    }

    #[DataProvider('clientRoutes')]
    public function test_guests_are_redirected_to_sign_in(string $method, string $route, bool $needsClient): void
    {
        $url = $needsClient ? route($route, Client::factory()->create()) : route($route);

        $this->{$method}($url)->assertRedirect(route('login'));
    }

    #[DataProvider('clientRoutes')]
    public function test_users_who_are_not_platform_admins_are_forbidden(string $method, string $route, bool $needsClient): void
    {
        $url = $needsClient ? route($route, Client::factory()->create()) : route($route);

        $this->actingAs(User::factory()->create())->{$method}($url, ['name' => 'Acme'])->assertForbidden();
    }

    public function test_index_lists_clients_by_name_with_their_status(): void
    {
        Client::factory()->create(['name' => 'Zebra Logistics', 'slug' => 'zebra']);
        Client::factory()->suspended()->create(['name' => 'Acme Design', 'slug' => 'acme']);

        $response = $this->actingAs($this->platformAdmin())->get(route('admin.clients.index'));

        $response->assertOk();
        $response->assertSeeInOrder(['Acme Design', '/acme', 'Suspended', 'Zebra Logistics', '/zebra', 'Active']);
    }

    public function test_index_shows_an_empty_state_when_there_are_no_clients(): void
    {
        $this->actingAs($this->platformAdmin())->get(route('admin.clients.index'))
            ->assertOk()
            ->assertSee('No clients yet');
    }

    public function test_store_creates_a_client_and_records_who_created_it(): void
    {
        $admin = $this->platformAdmin();

        $response = $this->actingAs($admin)->post(route('admin.clients.store'), [
            'name' => 'Acme Design',
            'slug' => 'acme',
        ]);

        $client = Client::sole();
        $response->assertRedirect(route('admin.clients.edit', $client));
        $response->assertSessionHas('status', 'Created Acme Design.');
        $this->assertSame('Acme Design', $client->name);
        $this->assertSame('acme', $client->slug);
        $this->assertTrue($client->creator->is($admin));
        $this->assertFalse($client->isSuspended());
    }

    public function test_store_derives_the_slug_from_the_name_when_it_is_left_empty(): void
    {
        $this->actingAs($this->platformAdmin())->post(route('admin.clients.store'), [
            'name' => '  Karoo Hardware & Co  ',
            'slug' => '',
        ]);

        $client = Client::sole();
        $this->assertSame('Karoo Hardware & Co', $client->name);
        $this->assertSame('karoo-hardware-co', $client->slug);
    }

    public function test_store_lowercases_the_slug(): void
    {
        $this->actingAs($this->platformAdmin())->post(route('admin.clients.store'), ['name' => 'Acme', 'slug' => 'ACME-Design']);

        $this->assertSame('acme-design', Client::sole()->slug);
    }

    public function test_store_requires_a_name(): void
    {
        $this->actingAs($this->platformAdmin())->post(route('admin.clients.store'), ['name' => '', 'slug' => 'acme'])
            ->assertSessionHasErrors(['name' => 'The name field is required.']);

        $this->assertSame(0, Client::count());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidSlugs(): array
    {
        return [
            'too short' => ['ab', 'The slug field must be at least 3 characters.'],
            'too long' => [str_repeat('a', 41), 'The slug field must not be greater than 40 characters.'],
            'spaces' => ['acme design', 'The slug may only use lowercase letters, numbers and single hyphens.'],
            'double hyphen' => ['acme--design', 'The slug may only use lowercase letters, numbers and single hyphens.'],
            'leading hyphen' => ['-acme', 'The slug may only use lowercase letters, numbers and single hyphens.'],
            'reserved' => ['admin', 'That slug is reserved by i2wT. Choose another.'],
            'all digits, like a Card ID' => ['13343150', 'The slug needs at least one letter, so it can\'t be mistaken for a Card ID.'],
        ];
    }

    #[DataProvider('invalidSlugs')]
    public function test_store_rejects_an_invalid_slug(string $slug, string $message): void
    {
        $this->actingAs($this->platformAdmin())->post(route('admin.clients.store'), ['name' => 'Acme', 'slug' => $slug])
            ->assertSessionHasErrors(['slug' => $message]);

        $this->assertSame(0, Client::count());
    }

    public function test_every_top_level_route_is_a_reserved_slug(): void
    {
        $topLevelSegments = collect(app('router')->getRoutes()->getRoutes())
            ->map(fn ($route): string => explode('/', $route->uri())[0])
            ->reject(fn (string $segment): bool => $segment === '' || str_starts_with($segment, '{'))
            ->unique()
            ->values();

        $this->assertNotEmpty($topLevelSegments);
        foreach ($topLevelSegments as $segment) {
            $this->assertContains($segment, Client::RESERVED_SLUGS, "/{$segment} is a route, so it must be a reserved slug.");
        }
    }

    public function test_store_rejects_a_slug_another_client_uses_even_if_that_client_is_deleted(): void
    {
        Client::factory()->create(['slug' => 'acme'])->delete();

        $this->actingAs($this->platformAdmin())->post(route('admin.clients.store'), ['name' => 'Acme', 'slug' => 'acme'])
            ->assertSessionHasErrors(['slug' => 'Another client already uses that slug.']);
    }

    public function test_store_ignores_a_suspended_at_value_in_the_request(): void
    {
        $this->actingAs($this->platformAdmin())->post(route('admin.clients.store'), [
            'name' => 'Acme',
            'slug' => 'acme',
            'suspended_at' => now()->toDateTimeString(),
        ]);

        $this->assertFalse(Client::sole()->isSuspended());
    }

    public function test_edit_shows_the_client_form(): void
    {
        $client = Client::factory()->create(['name' => 'Acme Design', 'slug' => 'acme']);

        $this->actingAs($this->platformAdmin())->get(route('admin.clients.edit', $client))
            ->assertOk()
            ->assertSee('value="Acme Design"', false)
            ->assertSee('value="acme"', false)
            ->assertSee('Suspend client');
    }

    public function test_update_saves_the_name_and_slug(): void
    {
        $client = Client::factory()->create(['name' => 'Acme', 'slug' => 'acme']);

        $this->actingAs($this->platformAdmin())->put(route('admin.clients.update', $client), ['name' => 'Acme Design', 'slug' => 'acme-design'])
            ->assertRedirect(route('admin.clients.edit', $client))
            ->assertSessionHas('status', 'Saved Acme Design.');

        $client->refresh();
        $this->assertSame('Acme Design', $client->name);
        $this->assertSame('acme-design', $client->slug);
    }

    public function test_update_keeps_the_clients_own_slug_without_a_uniqueness_error(): void
    {
        $client = Client::factory()->create(['slug' => 'acme']);

        $this->actingAs($this->platformAdmin())->put(route('admin.clients.update', $client), ['name' => 'Renamed', 'slug' => 'acme'])
            ->assertSessionHasNoErrors();
    }

    public function test_update_rejects_another_clients_slug(): void
    {
        Client::factory()->create(['slug' => 'acme']);
        $client = Client::factory()->create(['slug' => 'zebra']);

        $this->actingAs($this->platformAdmin())->put(route('admin.clients.update', $client), ['name' => 'Zebra', 'slug' => 'acme'])
            ->assertSessionHasErrors(['slug' => 'Another client already uses that slug.']);

        $this->assertSame('zebra', $client->fresh()->slug);
    }

    public function test_edit_returns_404_for_a_malformed_or_deleted_client_id(): void
    {
        $admin = $this->platformAdmin();
        $deleted = Client::factory()->create();
        $deleted->delete();

        $this->actingAs($admin)->get('/admin/clients/not-a-uuid/edit')->assertNotFound();
        $this->actingAs($admin)->get(route('admin.clients.edit', $deleted))->assertNotFound();
    }

    public function test_sidebar_shows_the_clients_link_only_to_platform_admins(): void
    {
        $this->actingAs($this->platformAdmin())->get(route('dashboard'))
            ->assertSee('href="'.route('admin.clients.index').'"', false);

        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertDontSee('href="'.route('admin.clients.index').'"', false);
    }
}

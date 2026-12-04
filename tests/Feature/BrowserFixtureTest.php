<?php

namespace Tests\Feature;

use App\Billing\PlanLimits;
use App\Enums\Role;
use App\Models\Card;
use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BrowserFixtureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function createFixture(): array
    {
        $this->assertSame(0, Artisan::call('i2wt:browser-fixture', ['action' => 'create']));

        return collect(explode("\n", trim(Artisan::output())))
            ->mapWithKeys(fn (string $line): array => [strstr($line, '=', true) => substr(strstr($line, '='), 1)])
            ->all();
    }

    public function test_create_makes_a_client_member_and_board_with_cards_and_prints_how_to_reach_them(): void
    {
        $fixture = $this->createFixture();

        $client = Client::where('slug', $fixture['SLUG'])->sole();
        $user = User::where('email', $fixture['EMAIL'])->sole();
        $this->assertStringStartsWith('browser-check-', $client->slug);
        $this->assertTrue(Hash::check($fixture['PASSWORD'], $user->password));
        $this->assertSame(Role::Admin, $user->roleIn($client));
        $this->assertTrue($user->hasTwoFactorEnabled());
        $this->assertSame('team', app(PlanLimits::class)->planFor($client)->code);
        $this->assertTrue(app(PlanLimits::class)->has($client, 'calendar'));
        $this->assertSame($user->two_factor_secret, $fixture['TWO_FACTOR_SECRET']);
        $this->assertSame(['To do', 'Doing', 'Done'], $client->boards()->sole()->swimlanes()->orderBy('position')->pluck('name')->all());
        $this->assertSame(3, Card::count());
        $this->assertStringStartsWith(route('client.home', $client).'/boards/', $fixture['BOARD_URL']);
    }

    public function test_delete_removes_the_fixture_client_and_its_user_only(): void
    {
        $other = User::factory()->create();
        $fixture = $this->createFixture();

        $this->artisan('i2wt:browser-fixture', ['action' => 'delete', '--slug' => $fixture['SLUG']])->assertSuccessful();

        $this->assertSame(0, Client::withTrashed()->count());
        $this->assertSame(0, Card::count());
        $this->assertSame([$other->id], User::pluck('id')->all());
    }

    public function test_delete_refuses_a_client_that_is_not_a_browser_check(): void
    {
        $client = Client::factory()->create(['slug' => 'acme']);

        $this->artisan('i2wt:browser-fixture', ['action' => 'delete', '--slug' => 'acme'])->assertFailed();

        $this->assertModelExists($client);
    }

    public function test_it_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('i2wt:browser-fixture', ['action' => 'create'])
            ->expectsOutput('The browser fixture only runs in the local or testing environment.')
            ->assertFailed();

        $this->assertSame(0, Client::count());
    }
}

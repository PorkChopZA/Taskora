<?php

namespace Tests\Feature\Client;

use App\Models\Client;
use App\Models\Membership;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeControllerTest extends TestCase
{
    use RefreshDatabase;

    private function homeFor(User $user, Client $client): HTMLDocument
    {
        $response = $this->actingAs($user)->get(route('client.home', $client))->assertOk();

        return HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    }

    public function test_the_home_page_renders_every_sample_card_with_the_sample_data_notice(): void
    {
        $membership = Membership::factory()->create();

        $this->actingAs($membership->user)->get(route('client.home', $membership->client))
            ->assertOk()
            ->assertSee('Sample data.')
            ->assertSeeInOrder(['Tasks completed', 'Sprint progress', 'Team activity', 'Time tracker', 'My tasks', 'Team status', 'Current project']);
    }

    public function test_the_top_bar_greets_the_user_in_the_client(): void
    {
        $client = Client::factory()->create(['name' => 'Acme Design']);
        $membership = Membership::factory()->for($client)->for(User::factory()->state(['name' => 'Nomvula Khumalo']))->create();

        $header = $this->homeFor($membership->user, $client)->querySelector('header');

        $this->assertStringContainsString('Nomvula Khumalo', $header->textContent);
        $this->assertStringContainsString('Welcome back to Acme Design', $header->textContent);
    }

    public function test_the_sidebar_shows_the_client_marks_overview_current_and_offers_a_switch(): void
    {
        $client = Client::factory()->create(['name' => 'Acme Design']);
        $membership = Membership::factory()->for($client)->create();

        $sidebar = $this->homeFor($membership->user, $client)->getElementById('app-sidebar');
        $current = $sidebar->querySelectorAll('[aria-current="page"]');

        $this->assertStringContainsString('Acme Design', $sidebar->textContent);
        $this->assertCount(1, $current);
        $this->assertSame(route('client.home', $client), $current->item(0)->getAttribute('href'));
        $this->assertNotNull($sidebar->querySelector('a[href="'.route('dashboard').'"]'));
    }

    public function test_members_see_planned_items_as_dimmed_and_no_members_link(): void
    {
        $membership = Membership::factory()->create();

        $nav = $this->homeFor($membership->user, $membership->client)->querySelector('#app-sidebar nav');
        $links = array_map(fn ($link): string => trim($link->textContent), iterator_to_array($nav->querySelectorAll('a')));
        $planned = array_map(fn ($item): string => trim($item->textContent), iterator_to_array($nav->querySelectorAll('[aria-disabled="true"]')));

        $this->assertSame(['Overview', 'Boards'], $links);
        $this->assertSame(['My tasks', 'Calendar', 'Reports', 'Settings', 'Support'], $planned);
    }

    public function test_client_administrators_get_a_members_link(): void
    {
        $membership = Membership::factory()->admin()->create();

        $nav = $this->homeFor($membership->user, $membership->client)->querySelector('#app-sidebar nav');

        $this->assertNotNull($nav->querySelector('a[href="'.route('client.members.index', $membership->client).'"]'));
    }

    public function test_activity_tabs_start_on_the_first_tab_with_the_other_panels_hidden(): void
    {
        $membership = Membership::factory()->create();
        $document = $this->homeFor($membership->user, $membership->client);

        $this->assertCount(3, $document->querySelectorAll('#activity-tab-0[aria-selected="true"], #activity-tab-1[aria-selected="false"], #activity-tab-2[aria-selected="false"]'));
        $this->assertFalse($document->getElementById('activity-panel-0')->hasAttribute('hidden'));
        $this->assertTrue($document->getElementById('activity-panel-1')->hasAttribute('hidden'));
        $this->assertTrue($document->getElementById('activity-panel-2')->hasAttribute('hidden'));
    }

    public function test_the_sidebar_shows_the_signed_in_user_with_a_sign_out_button(): void
    {
        $membership = Membership::factory()->for(User::factory()->state(['name' => 'Nomvula Khumalo', 'email' => 'nomvula@example.com']))->create();

        $sidebar = $this->homeFor($membership->user, $membership->client)->getElementById('app-sidebar');
        $signOut = $sidebar->querySelector('form[method="POST"]');

        $this->assertStringContainsString('nomvula@example.com', $sidebar->textContent);
        $this->assertSame(route('logout'), $signOut->getAttribute('action'));
    }
}

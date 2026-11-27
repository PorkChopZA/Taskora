<?php

namespace Tests\Feature;

use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private function dashboardFor(User $user): HTMLDocument
    {
        $response = $this->actingAs($user)->get(route('dashboard'))->assertOk();

        return HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    }

    public function test_guests_are_redirected_to_the_sign_in_page(): void
    {
        $response = $this->get(route('dashboard'));

        $response->assertRedirect(route('login'));
    }

    public function test_the_dashboard_renders_every_card_with_the_sample_data_notice(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('Sample data.');
        $response->assertSeeInOrder(['Tasks completed', 'Sprint progress', 'Team activity', 'Time tracker', 'My tasks', 'Team status', 'Current project']);
    }

    public function test_the_top_bar_greets_the_signed_in_user(): void
    {
        $user = User::factory()->create(['name' => 'Nomvula Khumalo']);

        $header = $this->dashboardFor($user)->querySelector('header');

        $this->assertStringContainsString('Nomvula Khumalo', $header->textContent);
        $this->assertStringContainsString('Welcome back', $header->textContent);
    }

    public function test_the_sidebar_shows_the_signed_in_user_with_a_sign_out_button(): void
    {
        $user = User::factory()->create(['name' => 'Nomvula Khumalo', 'email' => 'nomvula@example.com']);

        $sidebar = $this->dashboardFor($user)->getElementById('app-sidebar');
        $signOut = $sidebar->querySelector('form[method="POST"]');

        $this->assertStringContainsString('Nomvula Khumalo', $sidebar->textContent);
        $this->assertStringContainsString('nomvula@example.com', $sidebar->textContent);
        $this->assertSame(route('logout'), $signOut->getAttribute('action'));
        $this->assertNotNull($signOut->querySelector('input[name="_token"]'));
    }

    public function test_the_sidebar_marks_the_dashboard_as_the_current_page(): void
    {
        $current = $this->dashboardFor(User::factory()->create())->querySelectorAll('#app-sidebar [aria-current="page"]');

        $this->assertCount(1, $current);
        $this->assertSame(route('dashboard'), $current->item(0)->getAttribute('href'));
        $this->assertStringContainsString('Dashboard', $current->item(0)->textContent);
    }

    public function test_planned_sidebar_items_are_not_links(): void
    {
        $nav = $this->dashboardFor(User::factory()->create())->querySelector('#app-sidebar nav');

        $links = array_map(fn ($link): string => trim($link->textContent), iterator_to_array($nav->querySelectorAll('a')));
        $planned = array_map(fn ($item): string => trim($item->textContent), iterator_to_array($nav->querySelectorAll('[aria-disabled="true"]')));

        $this->assertSame(['Dashboard'], $links);
        $this->assertSame(['My tasks', 'Projects', 'Calendar', 'Teams', 'Reports', 'Settings', 'Support'], $planned);
    }

    public function test_activity_tabs_start_on_the_first_tab_with_the_other_panels_hidden(): void
    {
        $document = $this->dashboardFor(User::factory()->create());

        $selected = $document->querySelectorAll('#activity-tab-0[aria-selected="true"], #activity-tab-1[aria-selected="false"], #activity-tab-2[aria-selected="false"]');
        $this->assertCount(3, $selected);

        $this->assertFalse($document->getElementById('activity-panel-0')->hasAttribute('hidden'));
        $this->assertTrue($document->getElementById('activity-panel-1')->hasAttribute('hidden'));
        $this->assertTrue($document->getElementById('activity-panel-2')->hasAttribute('hidden'));
    }
}

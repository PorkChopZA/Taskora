<?php

namespace Tests\Feature\Client;

use App\Enums\Report;
use App\Models\Client;
use App\Models\Membership;
use App\Models\ReportViewer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Client administrators choose which reports each member may open (ADR-32).
 */
class ReportViewerControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private User $admin;

    private Membership $membership;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->create();
        $this->admin = Membership::factory()->for($this->client)->admin()->create()->user;
        $this->membership = Membership::factory()->for($this->client)->create();
    }

    /**
     * @return list<string>
     */
    private function reportsOf(Membership $membership): array
    {
        return ReportViewer::query()
            ->where('client_id', $membership->client_id)
            ->where('user_id', $membership->user_id)
            ->orderBy('report')
            ->pluck('report')
            ->map(fn (Report $report): string => $report->value)
            ->all();
    }

    public function test_the_members_page_shows_report_choices_for_members_only(): void
    {
        $this->actingAs($this->admin)->get(route('client.members.index', $this->client))
            ->assertOk()
            ->assertSee(route('client.members.reports.update', [$this->client, $this->membership]), false)
            ->assertDontSee(route('client.members.reports.update', [$this->client, $this->admin->memberships()->first()]), false)
            ->assertSee('Reports: all (administrators open every report)');
    }

    public function test_an_administrator_gives_and_takes_reports(): void
    {
        $this->actingAs($this->admin)
            ->put(route('client.members.reports.update', [$this->client, $this->membership]), ['reports' => ['open', 'completed']])
            ->assertRedirect(route('client.members.index', $this->client))
            ->assertSessionHas('status', "{$this->membership->user->name} can open Completed cards and Open cards.");
        $this->assertSame(['completed', 'open'], $this->reportsOf($this->membership));

        $this->actingAs($this->admin)
            ->put(route('client.members.reports.update', [$this->client, $this->membership]), ['reports' => ['open']]);
        $this->assertSame(['open'], $this->reportsOf($this->membership));

        $this->actingAs($this->admin)
            ->put(route('client.members.reports.update', [$this->client, $this->membership]), [])
            ->assertSessionHas('status', "{$this->membership->user->name} can open no reports.");
        $this->assertSame([], $this->reportsOf($this->membership));
    }

    public function test_the_choices_show_on_the_members_page(): void
    {
        (new ReportViewer)->forceFill(['client_id' => $this->client->id, 'user_id' => $this->membership->user_id, 'report' => Report::Open])->save();

        $this->actingAs($this->admin)->get(route('client.members.index', $this->client))
            ->assertSee('name="reports[]" value="open" checked', false)
            ->assertSee('name="reports[]" value="completed"  class', false);
    }

    public function test_unknown_reports_are_refused(): void
    {
        $this->actingAs($this->admin)
            ->put(route('client.members.reports.update', [$this->client, $this->membership]), ['reports' => ['velocity']])
            ->assertSessionHasErrors('reports.0');
        $this->assertSame([], $this->reportsOf($this->membership));
    }

    public function test_members_cannot_choose_reports(): void
    {
        $this->actingAs($this->membership->user)
            ->put(route('client.members.reports.update', [$this->client, $this->membership]), ['reports' => ['open']])
            ->assertForbidden();
        $this->assertSame([], $this->reportsOf($this->membership));
    }

    public function test_a_membership_of_another_client_is_not_found(): void
    {
        $elsewhere = Membership::factory()->create();

        $this->actingAs($this->admin)
            ->put(route('client.members.reports.update', [$this->client, $elsewhere]), ['reports' => ['open']])
            ->assertNotFound();
    }

    public function test_leaving_the_client_ends_report_access(): void
    {
        (new ReportViewer)->forceFill(['client_id' => $this->client->id, 'user_id' => $this->membership->user_id, 'report' => Report::Open])->save();
        $other = Membership::factory()->for($this->membership->user)->create();
        (new ReportViewer)->forceFill(['client_id' => $other->client_id, 'user_id' => $other->user_id, 'report' => Report::Open])->save();

        $this->membership->delete();

        $this->assertSame([], $this->reportsOf($this->membership));
        $this->assertSame(['open'], $this->reportsOf($other));
    }
}

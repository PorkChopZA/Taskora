<?php

namespace Tests\Feature\Client;

use App\Billing\PlanLimits;
use App\Enums\BillingPeriod;
use App\Enums\SubscriptionStatus;
use App\Models\Board;
use App\Models\Client;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Plans limit boards, people, the Calendar and reports, and a read-only plan refuses changes (ADR-33).
 */
class PlanLimitsTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->create(['name' => 'Acme Design']);
        $this->admin = Membership::factory()->for($this->client)->admin()->create()->user;
    }

    private function subscribe(string $code, SubscriptionStatus $status = SubscriptionStatus::Active, int $members = 1): Subscription
    {
        $subscription = new Subscription;
        $subscription->forceFill([
            'client_id' => $this->client->id,
            'plan_id' => Plan::query()->where('code', $code)->value('id'),
            'billing_period' => BillingPeriod::Monthly,
            'members' => $members,
            'amount_cents' => 0,
            'status' => $status,
            'provider' => Subscription::PROVIDER_PAYFAST,
            'grace_ends_at' => $status === SubscriptionStatus::PastDue ? now()->addDays(14) : null,
        ])->save();

        return $subscription;
    }

    public function test_the_four_plans_are_seeded_with_free_on_sale_and_paid_plans_waiting_for_prices(): void
    {
        $plans = Plan::query()->ordered()->get()->keyBy('code');

        $this->assertSame(['free', 'standard', 'pro', 'team'], $plans->keys()->all());
        $this->assertTrue($plans['free']->is_active);
        $this->assertFalse($plans['team']->is_active);
        $this->assertSame([1, 3, 5, null], $plans->map(fn (Plan $plan) => $plan->limits['max_boards'])->values()->all());
        $this->assertSame([false, true, true, true], $plans->map(fn (Plan $plan) => $plan->limits['calendar'])->values()->all());
        $this->assertSame(['basic', 'basic', 'advanced', 'custom'], $plans->map(fn (Plan $plan) => $plan->limits['reports'])->values()->all());
        $this->assertTrue($plans['team']->chargesPerMember());
        $this->assertSame(3, $plans['team']->included_members);
        $this->assertFalse($plans['pro']->chargesPerMember());
    }

    public function test_a_client_without_a_live_subscription_is_on_free(): void
    {
        $limits = new PlanLimits;
        $this->assertSame('free', $limits->planFor($this->client)->code);

        $this->subscribe('team', SubscriptionStatus::Pending);
        $this->subscribe('pro', SubscriptionStatus::Cancelled);
        $this->assertSame('free', (new PlanLimits)->planFor($this->client)->code);

        $this->subscribe('standard', SubscriptionStatus::PastDue);
        $this->assertSame('standard', (new PlanLimits)->planFor($this->client)->code);
    }

    public function test_team_prices_members_beyond_those_included(): void
    {
        $team = Plan::query()->where('code', 'team')->firstOrFail();
        $team->forceFill(['price_monthly_cents' => 19900, 'price_per_member_monthly_cents' => 4900, 'price_yearly_cents' => 199000, 'price_per_member_yearly_cents' => 49000])->save();

        $this->assertSame(19900, $team->priceCents(BillingPeriod::Monthly, 1));
        $this->assertSame(19900, $team->priceCents(BillingPeriod::Monthly, 3));
        $this->assertSame(19900 + 2 * 4900, $team->priceCents(BillingPeriod::Monthly, 5));
        $this->assertSame(199000 + 49000, $team->priceCents(BillingPeriod::Yearly, 4));
    }

    public function test_free_allows_one_active_board_and_archived_boards_free_the_place(): void
    {
        $board = Board::factory()->for($this->client)->create();

        $this->actingAs($this->admin)->get(route('client.boards.index', $this->client))
            ->assertSee('Acme Design is on Free, which allows 1 active board.')
            ->assertDontSee('Create board');
        $this->actingAs($this->admin)->post(route('client.boards.store', $this->client), ['name' => 'Second'])
            ->assertSessionHasErrors(['name' => 'Acme Design is on Free, which allows 1 active board. Archive a board, or move to a bigger plan on the Plan page.']);
        $this->assertSame(1, $this->client->boards()->count());

        $board->forceFill(['archived_at' => now()])->save();
        $this->actingAs($this->admin)->post(route('client.boards.store', $this->client), ['name' => 'Second'])->assertSessionHasNoErrors();
        $this->assertSame(2, $this->client->boards()->count());
    }

    public function test_standard_allows_three_boards(): void
    {
        $this->subscribe('standard');
        Board::factory()->count(2)->for($this->client)->create();

        $this->actingAs($this->admin)->post(route('client.boards.store', $this->client), ['name' => 'Third'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('client.boards.store', $this->client), ['name' => 'Fourth'])->assertSessionHasErrors('name');
        $this->assertSame(3, $this->client->boards()->count());
    }

    public function test_free_standard_and_pro_are_for_one_person(): void
    {
        $this->subscribe('pro');

        $this->actingAs($this->admin)->get(route('client.members.index', $this->client))
            ->assertSee('Pro is for one person. Move to Team on the Plan page to invite your team.');
        $this->actingAs($this->admin)->post(route('client.invitations.store', $this->client), ['email' => 'new@example.com', 'role' => 'member'])
            ->assertSessionHasErrors('email');
        $this->assertSame(0, Invitation::query()->count());
    }

    public function test_team_allows_as_many_people_as_are_paid_for_counting_invitations(): void
    {
        $this->subscribe('team', members: 3);
        Membership::factory()->for($this->client)->create();

        $this->actingAs($this->admin)->post(route('client.invitations.store', $this->client), ['email' => 'third@example.com', 'role' => 'member'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('client.invitations.store', $this->client), ['email' => 'fourth@example.com', 'role' => 'member'])
            ->assertSessionHasErrors(['email' => 'Acme Design pays for 3 members on Team, counting pending invitations. Add members on the Plan page.']);
        $this->assertSame(1, Invitation::query()->count());
    }

    public function test_the_calendar_needs_standard_or_above(): void
    {
        $this->actingAs($this->admin)->get(route('client.calendar', $this->client))
            ->assertForbidden()
            ->assertSee('The Calendar comes with the Standard, Pro and Team plans. Acme Design is on Free.')
            ->assertSee(route('client.plan.show', $this->client), false);

        $this->subscribe('standard');
        $this->actingAs($this->admin)->get(route('client.calendar', $this->client))->assertOk();
    }

    public function test_reports_are_on_every_plan(): void
    {
        $this->actingAs($this->admin)->get(route('client.reports.index', $this->client))->assertOk();
    }

    public function test_a_read_only_plan_refuses_changes_but_shows_everything(): void
    {
        $this->subscribe('standard', SubscriptionStatus::ReadOnly);
        $swimlane = Swimlane::factory()->for(Board::factory()->for($this->client)->create(['name' => 'Website']))->create();

        $this->actingAs($this->admin)->get(route('client.boards.show', [$this->client, $swimlane->board]))
            ->assertOk()
            ->assertSee("Acme Design is read-only because its plan isn't paid.", false);
        $this->actingAs($this->admin)->from(route('client.boards.show', [$this->client, $swimlane->board]))
            ->post(route('client.boards.swimlanes.cards.store', [$this->client, $swimlane->board, $swimlane]), ['title' => 'New card'])
            ->assertRedirect(route('client.boards.show', [$this->client, $swimlane->board]))
            ->assertSessionHasErrors(['plan' => "Acme Design's plan is read-only until it is paid. Open the Plan page to pay."]);
        $this->assertSame(0, $swimlane->cards()->count());

        $this->actingAs($this->admin)->postJson(route('client.boards.swimlanes.cards.store', [$this->client, $swimlane->board, $swimlane]), ['title' => 'New card'])
            ->assertForbidden();

        // The Plan page and Support still work.
        $this->actingAs($this->admin)->get(route('client.plan.show', $this->client))->assertOk();
        $this->actingAs($this->admin)->post(route('client.support.store', $this->client), ['subject' => 'Help', 'category' => 'other', 'message' => 'Please help'])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $this->client->supportTickets()->count());
    }

    public function test_a_past_due_plan_warns_administrators_and_keeps_working(): void
    {
        $this->subscribe('team', SubscriptionStatus::PastDue, members: 3);
        $member = Membership::factory()->for($this->client)->create()->user;

        $this->actingAs($this->admin)->get(route('client.home', $this->client))->assertSee('The last payment for Acme Design failed.');
        $this->actingAs($member)->get(route('client.home', $this->client))->assertDontSee('The last payment');
        $this->actingAs($this->admin)->post(route('client.boards.store', $this->client), ['name' => 'Still works'])->assertSessionHasNoErrors();
    }
}

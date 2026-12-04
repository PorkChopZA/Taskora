<?php

namespace Tests\Feature\Admin;

use App\Models\Membership;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Platform administrators edit the plans' prices and limits (ADR-33).
 */
class PlanControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return [
            'name' => 'Team',
            'price_monthly' => '299.00',
            'price_yearly' => '2990',
            'price_per_member_monthly' => '49.50',
            'price_per_member_yearly' => '495',
            'included_members' => 3,
            'max_boards' => '',
            'max_members' => '',
            'reports' => 'custom',
            'calendar' => '1',
            'team_calendar' => '1',
            'file_uploads' => '1',
            'outside_comments' => '1',
            'api' => '1',
            'is_active' => '1',
            ...$overrides,
        ];
    }

    public function test_only_platform_administrators_edit_plans(): void
    {
        $clientAdmin = Membership::factory()->admin()->create()->user;
        $team = Plan::query()->where('code', 'team')->firstOrFail();

        $this->actingAs($clientAdmin)->get(route('admin.plans.index'))->assertForbidden();
        $this->actingAs($clientAdmin)->patch(route('admin.plans.update', $team), $this->form())->assertForbidden();
    }

    public function test_prices_are_saved_in_cents_and_empty_limits_mean_unlimited(): void
    {
        $team = Plan::query()->where('code', 'team')->firstOrFail();

        $this->actingAs(User::factory()->platformAdmin()->create())->get(route('admin.plans.index'))->assertOk()->assertSee('Team (team)');
        $this->actingAs(User::factory()->platformAdmin()->create())->patch(route('admin.plans.update', $team), $this->form())
            ->assertRedirect(route('admin.plans.index').'#plan-team')
            ->assertSessionHas('status', 'Saved Team.');

        $team->refresh();
        $this->assertSame([29900, 299000, 4950, 49500], [$team->price_monthly_cents, $team->price_yearly_cents, $team->price_per_member_monthly_cents, $team->price_per_member_yearly_cents]);
        $this->assertTrue($team->is_active);
        $this->assertNull($team->limits['max_boards']);
        $this->assertNull($team->limits['max_members']);
        $this->assertTrue($team->chargesPerMember());
        $this->assertSame('custom', $team->limits['reports']);
        $this->assertTrue($team->limits['outside_comments']);
    }

    public function test_each_plan_has_its_own_tab_and_a_rejected_form_reopens_its_tab(): void
    {
        $admin = User::factory()->platformAdmin()->create();
        $plans = Plan::query()->ordered()->get();

        $page = $this->actingAs($admin)->get(route('admin.plans.index'))->assertOk();
        $page->assertSeeInOrder($plans->map(fn (Plan $plan): string => 'id="plans-tab-'.$plans->search($plan).'"')->all(), false);
        foreach ($plans->values() as $index => $plan) {
            $page->assertSee('id="plans-panel-'.$index.'"', false);
            $page->assertSee('id="plan-'.$plan->code.'"', false);
        }
        $page->assertSee('name="outside_comments"', false);
        $this->assertSame(0, $this->selectedTab($page->getContent()));

        $team = $plans->firstWhere('code', 'team');
        $this->actingAs($admin)->from(route('admin.plans.index'))
            ->patch(route('admin.plans.update', $team), $this->form(['plan' => 'team', 'price_monthly' => '-1']))
            ->assertSessionHasErrors('price_monthly');

        $teamIndex = $plans->search(fn (Plan $plan): bool => $plan->code === 'team');
        $this->assertSame($teamIndex, $this->selectedTab($this->actingAs($admin)->get(route('admin.plans.index'))->getContent()));
    }

    /**
     * The index of the plan tab that starts selected.
     */
    private function selectedTab(string $html): ?int
    {
        return preg_match('/id="plans-tab-(\d+)"\s+aria-controls="plans-panel-\d+"\s+aria-selected="true"/', $html, $match) === 1 ? (int) $match[1] : null;
    }

    public function test_existing_plans_offer_outside_comments_where_they_offer_file_uploads(): void
    {
        $limits = Plan::query()->ordered()->get()->mapWithKeys(fn (Plan $plan): array => [$plan->code => $plan->limits['outside_comments'] ?? null]);

        $this->assertSame(['free' => false, 'standard' => true, 'pro' => true, 'team' => true], $limits->all());
    }

    public function test_unticked_features_are_turned_off_and_free_stays_on_sale(): void
    {
        $free = Plan::query()->where('code', 'free')->firstOrFail();

        $this->actingAs(User::factory()->platformAdmin()->create())->patch(route('admin.plans.update', $free), [
            'name' => 'Free', 'price_monthly' => '0', 'price_yearly' => '0', 'price_per_member_monthly' => '0', 'price_per_member_yearly' => '0',
            'included_members' => 1, 'max_boards' => '2', 'max_members' => '1', 'reports' => 'basic',
        ])->assertSessionHasNoErrors();

        $free->refresh();
        $this->assertTrue($free->is_active);
        $this->assertSame(2, $free->limits['max_boards']);
        $this->assertFalse($free->limits['calendar']);
        $this->assertFalse($free->limits['api']);
        $this->assertFalse($free->limits['outside_comments']);
    }

    public function test_bad_values_are_refused(): void
    {
        $team = Plan::query()->where('code', 'team')->firstOrFail();

        $this->actingAs(User::factory()->platformAdmin()->create())->patch(route('admin.plans.update', $team), $this->form(['price_monthly' => '-1', 'reports' => 'premium', 'max_boards' => 'lots']))
            ->assertSessionHasErrors(['price_monthly', 'reports', 'max_boards']);
    }
}

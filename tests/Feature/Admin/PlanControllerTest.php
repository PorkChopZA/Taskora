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
            ->assertRedirect(route('admin.plans.index'))
            ->assertSessionHas('status', 'Saved Team.');

        $team->refresh();
        $this->assertSame([29900, 299000, 4950, 49500], [$team->price_monthly_cents, $team->price_yearly_cents, $team->price_per_member_monthly_cents, $team->price_per_member_yearly_cents]);
        $this->assertTrue($team->is_active);
        $this->assertNull($team->limits['max_boards']);
        $this->assertNull($team->limits['max_members']);
        $this->assertTrue($team->chargesPerMember());
        $this->assertSame('custom', $team->limits['reports']);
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
    }

    public function test_bad_values_are_refused(): void
    {
        $team = Plan::query()->where('code', 'team')->firstOrFail();

        $this->actingAs(User::factory()->platformAdmin()->create())->patch(route('admin.plans.update', $team), $this->form(['price_monthly' => '-1', 'reports' => 'premium', 'max_boards' => 'lots']))
            ->assertSessionHasErrors(['price_monthly', 'reports', 'max_boards']);
    }
}

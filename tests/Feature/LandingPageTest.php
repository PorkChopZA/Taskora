<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_see_the_landing_page_with_sign_in_and_sign_up_links(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('href="'.route('login').'"', false);
        $response->assertSee('href="'.route('register').'"', false);
        $response->assertSee('id="features"', false);
        $response->assertSee('Ask people outside your team for feedback on a card');
    }

    public function test_signed_in_users_go_to_the_dashboard(): void
    {
        $this->actingAs(User::factory()->create())->get('/')->assertRedirect(route('dashboard'));
    }

    public function test_every_plan_is_shown_with_its_limits_in_words(): void
    {
        $response = $this->get('/');

        foreach (Plan::query()->ordered()->get() as $plan) {
            $response->assertSee('data-plan="'.$plan->code.'"', false);
        }
        $response->assertSeeInOrder(['Free', '1 board', 'For one person']);
        $response->assertSeeInOrder(['Team', 'Unlimited boards', 'Team members, 3 included']);
    }

    public function test_a_plan_without_a_price_says_pricing_is_coming_and_cannot_be_chosen(): void
    {
        $response = $this->get('/');

        $response->assertSee('Pricing coming soon');
        $response->assertSee('Coming soon');
    }

    public function test_an_active_priced_plan_shows_its_prices_and_a_get_started_link(): void
    {
        Plan::query()->where('code', Plan::PRO)->firstOrFail()->update([
            'price_monthly_cents' => 14900,
            'price_yearly_cents' => 149000,
            'prices_include_vat' => true,
            'is_active' => true,
        ]);

        $response = $this->get('/');

        $response->assertSeeInOrder(['Pro', 'R149.00', 'or R1 490.00 a year', 'Get started']);
    }
}

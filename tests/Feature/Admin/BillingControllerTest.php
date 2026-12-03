<?php

namespace Tests\Feature\Admin;

use App\Billing\PlanLimits;
use App\Enums\BillingPeriod;
use App\Enums\SubscriptionStatus;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Platform administrators see every client's plan and set one by hand (ADR-33).
 */
class BillingControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.payfast' => ['merchant_id' => '10000100', 'merchant_key' => 'key', 'passphrase' => 'pass', 'sandbox' => true, 'verify_source' => true]]);
        Http::preventStrayRequests();
        Http::fake(['api.payfast.co.za/*' => Http::response(['code' => 200])]);
        $this->client = Client::factory()->create(['name' => 'Acme Design']);
        $this->admin = User::factory()->platformAdmin()->create();
    }

    public function test_the_billing_page_lists_clients_with_their_plan(): void
    {
        Client::factory()->onPlan(Plan::TEAM, 7)->create(['name' => 'Bayside Books']);

        $this->actingAs($this->admin)->get(route('admin.billing.index'))
            ->assertOk()
            ->assertSeeInOrder(['Acme Design', 'Free', 'Bayside Books', 'Team', 'by hand, 7 members']);
        $this->actingAs(Membership::factory()->admin()->create()->user)->get(route('admin.billing.index'))->assertForbidden();
    }

    public function test_setting_a_plan_by_hand_ends_the_payfast_subscription(): void
    {
        $paid = new Subscription;
        $paid->forceFill([
            'client_id' => $this->client->id, 'plan_id' => Plan::query()->where('code', 'standard')->value('id'),
            'billing_period' => BillingPeriod::Monthly, 'members' => 1, 'amount_cents' => 9900,
            'status' => SubscriptionStatus::Active, 'provider' => Subscription::PROVIDER_PAYFAST, 'payfast_token' => 'abc',
        ])->save();

        $this->actingAs($this->admin)->put(route('admin.clients.plan.update', $this->client), ['plan' => 'team', 'members' => 10])
            ->assertSessionHas('status', 'Acme Design is now on Team.');

        Http::assertSent(fn (HttpRequest $request): bool => str_contains($request->url(), 'subscriptions/abc/cancel'));
        $this->assertSame(SubscriptionStatus::Cancelled, $paid->fresh()->status);
        $limits = new PlanLimits;
        $this->assertSame('team', $limits->planFor($this->client)->code);
        $this->assertSame(10, $limits->memberCapacity($this->client));
    }

    public function test_the_client_page_shows_the_plan_and_sets_it(): void
    {
        $page = route('admin.clients.edit', $this->client);

        $this->actingAs($this->admin)->get($page)
            ->assertOk()
            ->assertSee('data-admin-client-plan-form', false)
            ->assertSee('No paid plan.')
            ->assertSee('0 of 1');

        $this->actingAs($this->admin)->from($page)->put(route('admin.clients.plan.update', $this->client), ['plan' => 'pro'])
            ->assertRedirect($page)
            ->assertSessionHas('status', 'Acme Design is now on Pro.');

        $this->actingAs($this->admin)->get($page)
            ->assertSee('Set by hand.')
            ->assertSee('0 of 5');
        $this->assertSame('pro', (new PlanLimits)->planFor($this->client)->code);
    }

    public function test_the_client_page_warns_when_the_client_pays_through_payfast(): void
    {
        $paid = new Subscription;
        $paid->forceFill([
            'client_id' => $this->client->id, 'plan_id' => Plan::query()->where('code', 'standard')->value('id'),
            'billing_period' => BillingPeriod::Monthly, 'members' => 1, 'amount_cents' => 9900,
            'status' => SubscriptionStatus::Active, 'provider' => Subscription::PROVIDER_PAYFAST, 'payfast_token' => 'abc',
        ])->save();

        $this->actingAs($this->admin)->get(route('admin.clients.edit', $this->client))
            ->assertSee('Paid through PayFast, monthly')
            ->assertSee('Acme Design pays through PayFast: setting a plan here stops PayFast charging them.');
    }

    public function test_setting_free_removes_the_paid_plan(): void
    {
        $client = Client::factory()->onPlan(Plan::PRO)->create();

        $this->actingAs($this->admin)->put(route('admin.clients.plan.update', $client), ['plan' => 'free'])->assertSessionHasNoErrors();

        $this->assertSame('free', (new PlanLimits)->planFor($client)->code);
        Http::assertNothingSent();
    }
}

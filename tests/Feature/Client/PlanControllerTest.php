<?php

namespace Tests\Feature\Client;

use App\Billing\PayFast;
use App\Billing\PlanLimits;
use App\Enums\BillingPeriod;
use App\Enums\SubscriptionStatus;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * A client's Plan page: buying through PayFast, Team members, cancelling (ADR-33).
 */
class PlanControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Date::setTestNow('2026-12-03 10:00:00');
        config(['services.payfast' => ['merchant_id' => '10000100', 'merchant_key' => '46f0cd694581a', 'passphrase' => 'test-passphrase', 'sandbox' => true, 'verify_source' => false]]);
        Http::preventStrayRequests();

        Plan::query()->where('code', 'standard')->update(['price_monthly_cents' => 9900, 'price_yearly_cents' => 99000, 'is_active' => true]);
        Plan::query()->where('code', 'team')->update(['price_monthly_cents' => 29900, 'price_per_member_monthly_cents' => 4900, 'is_active' => true]);

        $this->client = Client::factory()->create(['name' => 'Acme Design']);
        $this->admin = Membership::factory()->for($this->client)->admin()->create(['user_id' => User::factory()->create(['name' => 'Thandi Nkosi', 'email' => 'thandi@example.com'])])->user;
    }

    private function subscription(string $code, array $attributes = []): Subscription
    {
        $subscription = new Subscription;
        $subscription->forceFill([
            'client_id' => $this->client->id,
            'plan_id' => Plan::query()->where('code', $code)->value('id'),
            'billing_period' => BillingPeriod::Monthly,
            'members' => 1,
            'amount_cents' => 9900,
            'status' => SubscriptionStatus::Active,
            'provider' => Subscription::PROVIDER_PAYFAST,
            'payfast_token' => 'token-'.$code,
            'current_period_ends_at' => now()->addDays(20),
            ...$attributes,
        ])->save();

        return $subscription;
    }

    public function test_only_client_administrators_open_the_plan_page(): void
    {
        $member = Membership::factory()->for($this->client)->create()->user;

        $this->actingAs($member)->get(route('client.plan.show', $this->client))->assertForbidden();
        $this->actingAs($this->admin)->get(route('client.plan.show', $this->client))
            ->assertOk()
            ->assertSee('Free, for one person.')
            ->assertSee('R99.00 a month')
            ->assertSee('Price coming soon')
            ->assertSee('Unlimited boards')
            ->assertSee('0 of 1')
            ->assertSee('2 of 1')
            ->assertSee('You have more than Free allows. Nothing is removed')->tap(fn ($r) => fwrite(STDERR, substr($r->getContent(), strpos($r->getContent(), 'data-usage-boards'), 300)));
    }

    public function test_checkout_is_off_until_payfast_is_configured(): void
    {
        config(['services.payfast.merchant_id' => null]);

        $this->actingAs($this->admin)->get(route('client.plan.show', $this->client))
            ->assertSee("Online payment isn't set up yet.", false)
            ->assertDontSee('data-checkout="standard"', false);
        $this->actingAs($this->admin)->post(route('client.plan.checkout', $this->client), ['plan' => 'standard', 'period' => 'monthly'])
            ->assertSessionHasErrors('plan');
        $this->assertSame(0, Subscription::query()->count());
    }

    public function test_checkout_makes_a_pending_subscription_and_a_signed_payfast_form(): void
    {
        $response = $this->actingAs($this->admin)->post(route('client.plan.checkout', $this->client), ['plan' => 'standard', 'period' => 'monthly'])
            ->assertOk()
            ->assertSee('action="https://sandbox.payfast.co.za/eng/process"', false);

        $subscription = Subscription::query()->sole();
        $this->assertSame(SubscriptionStatus::Pending, $subscription->status);
        $this->assertSame(9900, $subscription->amount_cents);

        $fields = [];
        foreach (HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR)->querySelectorAll('[data-payfast-form] input[type=hidden]') as $input) {
            $fields[$input->getAttribute('name')] = $input->getAttribute('value');
        }

        $this->assertSame($subscription->id, $fields['m_payment_id']);
        $this->assertSame('99.00', $fields['amount']);
        $this->assertSame('99.00', $fields['recurring_amount']);
        $this->assertSame('3', $fields['frequency']);
        $this->assertSame('1', $fields['subscription_type']);
        $this->assertSame('Thandi', $fields['name_first']);
        $this->assertSame(route('payfast.notify'), $fields['notify_url']);
        $this->assertSame(PayFast::signature($fields, 'test-passphrase'), $fields['signature']);
        $this->assertNotContains('test-passphrase', $fields);

        // The plan only changes when PayFast confirms the payment.
        $this->assertSame('free', app(PlanLimits::class)->planFor($this->client)->code);
    }

    public function test_team_checkout_charges_members_beyond_those_included(): void
    {
        Membership::factory()->count(4)->for($this->client)->create();

        $this->actingAs($this->admin)->post(route('client.plan.checkout', $this->client), ['plan' => 'team', 'period' => 'monthly', 'members' => 2])->assertOk();

        // At least the 3 included; the form asks for at least the people the client has.
        $this->assertSame(3, Subscription::query()->sole()->members);
        $this->assertSame(29900, Subscription::query()->sole()->amount_cents);

        $this->actingAs($this->admin)->post(route('client.plan.checkout', $this->client), ['plan' => 'team', 'period' => 'monthly', 'members' => 6])->assertOk();
        $latest = Subscription::query()->where('status', SubscriptionStatus::Pending)->sole();
        $this->assertSame(29900 + 3 * 4900, $latest->amount_cents);
    }

    public function test_plans_not_on_sale_or_without_a_price_cannot_be_bought(): void
    {
        $this->actingAs($this->admin)->post(route('client.plan.checkout', $this->client), ['plan' => 'pro', 'period' => 'monthly'])
            ->assertSessionHasErrors(['plan' => "Pro can't be bought yet."]);
        $this->actingAs($this->admin)->post(route('client.plan.checkout', $this->client), ['plan' => 'team', 'period' => 'yearly'])
            ->assertSessionHasErrors('plan');
        $this->actingAs($this->admin)->post(route('client.plan.checkout', $this->client), ['plan' => 'free', 'period' => 'monthly'])
            ->assertSessionHasErrors('plan');
        $this->assertSame(0, Subscription::query()->count());
    }

    public function test_leaving_payfast_without_paying_drops_the_checkout(): void
    {
        $this->subscription('standard', ['status' => SubscriptionStatus::Pending, 'payfast_token' => null]);

        $this->actingAs($this->admin)->get(route('client.plan.cancelled', $this->client))
            ->assertRedirect(route('client.plan.show', $this->client))
            ->assertSessionHas('status', "Checkout cancelled. Your plan hasn't changed.");
        $this->assertSame(SubscriptionStatus::Cancelled, Subscription::query()->sole()->status);
    }

    public function test_cancelling_stops_payfast_and_keeps_the_plan_until_the_period_ends(): void
    {
        Http::fake(['api.payfast.co.za/*' => Http::response(['code' => 200, 'status' => 'success'])]);
        $subscription = $this->subscription('standard');

        $this->actingAs($this->admin)->delete(route('client.plan.cancel', $this->client))
            ->assertRedirect(route('client.plan.show', $this->client))
            ->assertSessionHas('status', 'Your Standard plan is cancelled. It stays active until 23 December 2026. After that, Acme Design is on Free. Nothing is deleted.');

        Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'PUT'
            && $request->url() === 'https://api.payfast.co.za/subscriptions/token-standard/cancel?testing=true'
            && $request->hasHeader('merchant-id', '10000100')
            && $request->hasHeader('signature'));
        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertNotNull($subscription->cancelled_at);
    }

    public function test_a_failed_cancel_at_payfast_changes_nothing(): void
    {
        Http::fake(['api.payfast.co.za/*' => Http::response(['status' => 'failed'], 500)]);
        $subscription = $this->subscription('standard');

        $this->actingAs($this->admin)->delete(route('client.plan.cancel', $this->client))->assertSessionHasErrors('plan');
        $this->assertNull($subscription->fresh()->cancelled_at);
    }

    public function test_team_members_change_the_payfast_amount_from_the_next_payment(): void
    {
        Http::fake(['api.payfast.co.za/*' => Http::response(['code' => 200, 'status' => 'success'])]);
        $subscription = $this->subscription('team', ['members' => 3, 'amount_cents' => 29900]);

        $this->actingAs($this->admin)->put(route('client.plan.members', $this->client), ['members' => 5])
            ->assertSessionHas('status', 'Acme Design now pays for 5 members.');

        Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'PATCH'
            && str_starts_with($request->url(), 'https://api.payfast.co.za/subscriptions/token-team/update')
            && $request['amount'] === 29900 + 2 * 4900);
        $this->assertSame(5, $subscription->fresh()->members);
        $this->assertSame(39700, $subscription->fresh()->amount_cents);
    }

    public function test_members_cannot_drop_below_the_people_in_the_client(): void
    {
        $subscription = $this->subscription('team', ['members' => 5, 'amount_cents' => 39700]);
        Membership::factory()->count(3)->for($this->client)->create();

        $this->actingAs($this->admin)->put(route('client.plan.members', $this->client), ['members' => 3])
            ->assertSessionHasErrors(['members' => 'Pay for at least 4 members: the people you have now, and pending invitations.']);
        $this->assertSame(5, $subscription->fresh()->members);
    }
}

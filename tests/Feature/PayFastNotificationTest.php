<?php

namespace Tests\Feature;

use App\Enums\BillingPeriod;
use App\Enums\SubscriptionStatus;
use App\Mail\BillingNoticeMail;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * PayFast's notifications (ITN) change subscriptions only after every check passes (ADR-33).
 */
class PayFastNotificationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSPHRASE = 'test-passphrase';

    private Client $client;

    /**
     * What PayFast's server confirmation answers.
     */
    private string $confirmation = 'VALID';

    protected function setUp(): void
    {
        parent::setUp();

        Date::setTestNow('2026-12-03 10:00:00');
        Mail::fake();
        config(['services.payfast' => ['merchant_id' => '10000100', 'merchant_key' => '46f0cd694581a', 'passphrase' => self::PASSPHRASE, 'sandbox' => true, 'verify_source' => false]]);
        Http::preventStrayRequests();
        Http::fake([
            'sandbox.payfast.co.za/eng/query/validate' => fn () => Http::response($this->confirmation),
            'api.payfast.co.za/*' => Http::response(['code' => 200, 'status' => 'success']),
        ]);

        $this->client = Client::factory()->create(['name' => 'Acme Design']);
        Membership::factory()->for($this->client)->admin()->create();
    }

    private function subscription(SubscriptionStatus $status, array $attributes = []): Subscription
    {
        $subscription = new Subscription;
        $subscription->forceFill([
            'client_id' => $this->client->id,
            'plan_id' => Plan::query()->where('code', 'standard')->value('id'),
            'billing_period' => BillingPeriod::Monthly,
            'members' => 1,
            'amount_cents' => 9900,
            'status' => $status,
            'provider' => Subscription::PROVIDER_PAYFAST,
            ...$attributes,
        ])->save();

        return $subscription;
    }

    /**
     * Post a notification the way PayFast does: fields in order, signed over all of them with the passphrase.
     *
     * @param  array<string, string>  $overrides
     */
    private function notify(Subscription $subscription, array $overrides = [], ?string $signature = null): TestResponse
    {
        $fields = [
            'm_payment_id' => $subscription->id,
            'pf_payment_id' => '1089250',
            'payment_status' => 'COMPLETE',
            'item_name' => 'i2wT Standard (Monthly) for Acme Design',
            'item_description' => '',
            'amount_gross' => '99.00',
            'amount_fee' => '-2.28',
            'amount_net' => '96.72',
            'custom_str1' => '',
            'name_first' => 'Thandi',
            'name_last' => 'Nkosi',
            'email_address' => 'thandi@example.com',
            'merchant_id' => '10000100',
            'token' => 'dc0521d3-55fe-269b-fa00-b647310d760f',
            'billing_date' => '2026-12-03',
            ...$overrides,
        ];

        $pairs = array_map(fn (string $key): string => $key.'='.urlencode($fields[$key]), array_keys($fields));
        $fields['signature'] = $signature ?? md5(implode('&', $pairs).'&passphrase='.urlencode(self::PASSPHRASE));

        return $this->post(route('payfast.notify'), $fields);
    }

    public function test_a_confirmed_first_payment_activates_the_checkout_and_ends_the_old_plan(): void
    {
        $old = $this->subscription(SubscriptionStatus::Active, ['provider' => Subscription::PROVIDER_MANUAL]);
        $older = $this->subscription(SubscriptionStatus::Active, ['payfast_token' => 'old-token']);
        $checkout = $this->subscription(SubscriptionStatus::Pending);

        $this->notify($checkout)->assertOk();

        $checkout->refresh();
        $this->assertSame(SubscriptionStatus::Active, $checkout->status);
        $this->assertSame('dc0521d3-55fe-269b-fa00-b647310d760f', $checkout->payfast_token);
        $this->assertSame('2027-01-03', $checkout->current_period_ends_at->toDateString());
        $this->assertSame(SubscriptionStatus::Cancelled, $old->fresh()->status);
        $this->assertSame(SubscriptionStatus::Cancelled, $older->fresh()->status);
        Http::assertSent(fn (HttpRequest $request): bool => str_contains($request->url(), 'subscriptions/old-token/cancel'));
        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === 'https://sandbox.payfast.co.za/eng/query/validate');

        $payment = Payment::query()->sole();
        $this->assertSame(9900, $payment->amount_gross_cents);
        $this->assertSame(-228, $payment->amount_fee_cents);
        $this->assertSame('COMPLETE', $payment->payment_status);
    }

    public function test_a_repeated_notification_is_recorded_once(): void
    {
        $checkout = $this->subscription(SubscriptionStatus::Pending);

        $this->notify($checkout)->assertOk();
        $this->notify($checkout)->assertOk();

        $this->assertSame(1, Payment::query()->count());
    }

    public function test_a_wrong_signature_changes_nothing(): void
    {
        $checkout = $this->subscription(SubscriptionStatus::Pending);

        $this->notify($checkout, signature: md5('forged'))->assertOk();

        $this->assertSame(SubscriptionStatus::Pending, $checkout->fresh()->status);
        $this->assertSame(0, Payment::query()->count());
        Http::assertNothingSent();
    }

    public function test_a_wrong_amount_changes_nothing(): void
    {
        $checkout = $this->subscription(SubscriptionStatus::Pending);

        $this->notify($checkout, ['amount_gross' => '9.90'])->assertOk();

        $this->assertSame(SubscriptionStatus::Pending, $checkout->fresh()->status);
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_a_notification_payfast_does_not_confirm_changes_nothing(): void
    {
        $this->confirmation = 'INVALID';
        $checkout = $this->subscription(SubscriptionStatus::Pending);

        $this->notify($checkout)->assertOk();

        $this->assertSame(SubscriptionStatus::Pending, $checkout->fresh()->status);
    }

    public function test_a_notification_from_anywhere_but_payfast_changes_nothing(): void
    {
        config(['services.payfast.verify_source' => true]);
        $checkout = $this->subscription(SubscriptionStatus::Pending);

        // Tests come from 127.0.0.1, which is never one of PayFast's addresses.
        $this->notify($checkout)->assertOk();

        $this->assertSame(SubscriptionStatus::Pending, $checkout->fresh()->status);
    }

    public function test_a_recurring_payment_renews_the_period_and_ends_the_grace_period(): void
    {
        $subscription = $this->subscription(SubscriptionStatus::ReadOnly, ['payfast_token' => 'dc0521d3-55fe-269b-fa00-b647310d760f', 'grace_ends_at' => now()->subDay()]);

        // Recurring notifications are matched by the token too.
        $this->notify($subscription, ['m_payment_id' => '', 'pf_payment_id' => '1089300'])->assertOk();

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertNull($subscription->grace_ends_at);
        $this->assertSame('2027-01-03', $subscription->current_period_ends_at->toDateString());
    }

    public function test_a_failed_payment_starts_the_grace_period_and_tells_administrators(): void
    {
        $subscription = $this->subscription(SubscriptionStatus::Active, ['payfast_token' => 'dc0521d3-55fe-269b-fa00-b647310d760f']);

        $this->notify($subscription, ['payment_status' => 'FAILED'])->assertOk();

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::PastDue, $subscription->status);
        $this->assertSame('2026-12-17', $subscription->grace_ends_at->toDateString());
        Mail::assertQueued(BillingNoticeMail::class, fn (BillingNoticeMail $mail): bool => $mail->heading === 'Payment for your i2wT plan failed');
    }

    public function test_cancelling_at_payfast_moves_the_client_to_free(): void
    {
        $subscription = $this->subscription(SubscriptionStatus::Active, ['payfast_token' => 'dc0521d3-55fe-269b-fa00-b647310d760f']);

        $this->notify($subscription, ['payment_status' => 'CANCELLED', 'amount_gross' => '0.00'])->assertOk();

        $this->assertSame(SubscriptionStatus::Cancelled, $subscription->fresh()->status);
    }

    public function test_a_plan_cancelled_on_the_plan_page_runs_to_the_end_of_its_period(): void
    {
        $subscription = $this->subscription(SubscriptionStatus::Active, ['payfast_token' => 'dc0521d3-55fe-269b-fa00-b647310d760f', 'cancelled_at' => now(), 'current_period_ends_at' => now()->addDays(10)]);

        $this->notify($subscription, ['payment_status' => 'CANCELLED', 'amount_gross' => '0.00'])->assertOk();

        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);
    }

    public function test_an_unknown_subscription_is_ignored(): void
    {
        $this->post(route('payfast.notify'), ['m_payment_id' => 'nonsense', 'payment_status' => 'COMPLETE'])->assertOk();

        $this->assertSame(0, Payment::query()->count());
        Http::assertNothingSent();
    }
}

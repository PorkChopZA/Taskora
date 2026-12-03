<?php

namespace Tests\Feature;

use App\Enums\BillingPeriod;
use App\Enums\SubscriptionStatus;
use App\Mail\BillingNoticeMail;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The daily billing checks, `i2wt:billing` (ADR-33).
 */
class RunBillingTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        Date::setTestNow('2026-12-03 02:30:00');
        Mail::fake();
        $this->client = Client::factory()->create();
        Membership::factory()->for($this->client)->admin()->create();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function subscription(array $attributes): Subscription
    {
        $subscription = new Subscription;
        $subscription->forceFill([
            'client_id' => $this->client->id,
            'plan_id' => Plan::query()->where('code', 'pro')->value('id'),
            'billing_period' => BillingPeriod::Monthly,
            'members' => 1,
            'amount_cents' => 19900,
            'status' => SubscriptionStatus::Active,
            'provider' => Subscription::PROVIDER_PAYFAST,
            ...$attributes,
        ])->save();

        return $subscription;
    }

    public function test_the_daily_checks(): void
    {
        $missedRenewal = $this->subscription(['current_period_ends_at' => now()->subDays(4)]);
        $stillInLeeway = $this->subscription(['current_period_ends_at' => now()->subDays(2)]);
        $graceOver = $this->subscription(['status' => SubscriptionStatus::PastDue, 'grace_ends_at' => now()->subMinute()]);
        $inGrace = $this->subscription(['status' => SubscriptionStatus::PastDue, 'grace_ends_at' => now()->addDay()]);
        $cancelledEnded = $this->subscription(['cancelled_at' => now()->subMonth(), 'current_period_ends_at' => now()->subHour()]);
        $cancelledRunning = $this->subscription(['cancelled_at' => now()->subDay(), 'current_period_ends_at' => now()->addDays(5)]);
        $manual = $this->subscription(['provider' => Subscription::PROVIDER_MANUAL, 'current_period_ends_at' => null]);
        $oldCheckout = $this->subscription(['status' => SubscriptionStatus::Pending, 'created_at' => now()->subDays(3)]);
        $newCheckout = $this->subscription(['status' => SubscriptionStatus::Pending, 'created_at' => now()->subHour()]);

        $this->artisan('i2wt:billing')
            ->expectsOutput('Overdue: 1. Read-only: 1. Ended: 1. Dropped checkouts: 1. Choices cleared: 0. Waiting for a choice: 0.')
            ->assertSuccessful();

        $this->assertSame(SubscriptionStatus::PastDue, $missedRenewal->fresh()->status);
        $this->assertSame('2026-12-17', $missedRenewal->fresh()->grace_ends_at->toDateString());
        $this->assertSame(SubscriptionStatus::Active, $stillInLeeway->fresh()->status);
        $this->assertSame(SubscriptionStatus::ReadOnly, $graceOver->fresh()->status);
        $this->assertSame(SubscriptionStatus::PastDue, $inGrace->fresh()->status);
        $this->assertSame(SubscriptionStatus::Cancelled, $cancelledEnded->fresh()->status);
        $this->assertSame(SubscriptionStatus::Active, $cancelledRunning->fresh()->status);
        $this->assertSame(SubscriptionStatus::Active, $manual->fresh()->status);
        $this->assertSame(SubscriptionStatus::Cancelled, $oldCheckout->fresh()->status);
        $this->assertSame(SubscriptionStatus::Pending, $newCheckout->fresh()->status);

        Mail::assertQueued(BillingNoticeMail::class, fn (BillingNoticeMail $mail): bool => $mail->heading === 'Your i2wT plan is read-only');
        Mail::assertQueued(BillingNoticeMail::class, fn (BillingNoticeMail $mail): bool => $mail->heading === 'Payment for your i2wT plan failed');
    }

    public function test_it_is_scheduled_daily(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('i2wt:billing')->assertSuccessful();
    }
}

<?php

namespace App\Billing;

use App\Enums\BillingPeriod;
use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Mail\BillingNoticeMail;
use App\Models\Board;
use App\Models\Client;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Throwable;

/**
 * The only place that changes subscriptions (ADR-33): checkouts, PayFast notifications, cancelling, Team member
 * counts, plans set by hand, and the daily grace-period checks. Nothing here deletes a client's data: without a
 * live subscription a client is on Free. A client left over its new plan's limits chooses what to keep (ADR-34); its
 * administrators are told when that happens.
 */
class Subscriptions
{
    public const GRACE_DAYS = 14;

    /**
     * Days after a period ends without a payment before the subscription counts as overdue.
     */
    public const RENEWAL_LEEWAY_DAYS = 3;

    /**
     * Days a checkout can wait for PayFast's confirmation before it's dropped.
     */
    public const PENDING_DAYS = 2;

    public function __construct(private readonly PayFast $payFast) {}

    /**
     * A pending subscription for a PayFast checkout. It becomes active only when PayFast's notification confirms the
     * first payment. Earlier unconfirmed checkouts of the client are dropped.
     */
    public function startCheckout(Client $client, Plan $plan, BillingPeriod $period, int $members, User $buyer): Subscription
    {
        if (! $plan->isPurchasable($period)) {
            throw new InvalidArgumentException("{$plan->name} can't be bought yet.");
        }

        $members = $plan->chargesPerMember() ? max($plan->included_members, $members) : 1;

        return DB::transaction(function () use ($client, $plan, $period, $members, $buyer): Subscription {
            $client->subscriptions()->where('status', SubscriptionStatus::Pending)->update(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now()]);

            $subscription = new Subscription;
            $subscription->forceFill([
                'client_id' => $client->getKey(),
                'plan_id' => $plan->getKey(),
                'billing_period' => $period,
                'members' => $members,
                'amount_cents' => $plan->priceCents($period, $members),
                'status' => SubscriptionStatus::Pending,
                'provider' => Subscription::PROVIDER_PAYFAST,
                'created_by' => $buyer->getKey(),
            ])->save();

            return $subscription;
        });
    }

    /**
     * The subscription a PayFast notification is about: our ID in m_payment_id, or PayFast's subscription token.
     *
     * @param  array<string, mixed>  $data
     */
    public function forNotification(array $data): ?Subscription
    {
        $id = (string) ($data['m_payment_id'] ?? '');
        $token = (string) ($data['token'] ?? '');

        return Subscription::query()->withoutGlobalScopes()
            ->where(fn ($query) => $query
                ->when($id !== '', fn ($byId) => $byId->whereKey($id))
                ->when($token !== '', fn ($byToken) => $byToken->orWhere('payfast_token', $token)))
            ->when($id === '' && $token === '', fn ($query) => $query->whereRaw('1 = 0'))
            ->first();
    }

    /**
     * Apply a notification that passed PayFast's checks. COMPLETE activates a checkout or renews the period; FAILED
     * starts the grace period; CANCELLED (from PayFast's side) moves the client to Free. A notification PayFast sends
     * again is ignored. Returns what happened, for the log.
     *
     * @param  array<string, mixed>  $data
     */
    public function applyNotification(Subscription $subscription, array $data): string
    {
        $status = strtoupper((string) ($data['payment_status'] ?? ''));
        $paymentId = (string) ($data['pf_payment_id'] ?? '');

        return DB::transaction(function () use ($subscription, $data, $status, $paymentId): string {
            $subscription = Subscription::query()->withoutGlobalScopes()->whereKey($subscription->getKey())->lockForUpdate()->firstOrFail();

            if ($paymentId === '' || Payment::query()->withoutGlobalScopes()->where('pf_payment_id', $paymentId)->exists()) {
                return 'duplicate';
            }

            $payment = new Payment;
            $payment->forceFill([
                'client_id' => $subscription->client_id,
                'subscription_id' => $subscription->getKey(),
                'pf_payment_id' => $paymentId,
                'payment_status' => $status,
                'amount_gross_cents' => PayFast::cents((string) ($data['amount_gross'] ?? '0')),
                'amount_fee_cents' => isset($data['amount_fee']) ? PayFast::cents((string) $data['amount_fee']) : null,
                'received_at' => now(),
            ])->save();

            return match ($status) {
                'COMPLETE' => $this->paid($subscription, (string) ($data['token'] ?? '')),
                'FAILED' => $this->failed($subscription),
                'CANCELLED' => $this->cancelledAtPayFast($subscription),
                default => 'recorded',
            };
        });
    }

    /**
     * The client cancels: PayFast stops charging, and the plan runs to the end of the period already paid. A plan
     * set by hand ends at once.
     */
    public function cancel(Subscription $subscription): void
    {
        if ($subscription->isPayFast() && $subscription->payfast_token) {
            $this->payFast->cancel($subscription->payfast_token);
        }

        $subscription->forceFill(['cancelled_at' => now()]);

        if (! $subscription->isPayFast() || $subscription->current_period_ends_at === null || $subscription->current_period_ends_at->isPast()) {
            $subscription->status = SubscriptionStatus::Cancelled;
        }

        $subscription->save();

        if ($subscription->status === SubscriptionStatus::Cancelled) {
            $this->tellIfOverLimits($subscription->client_id);
        }
    }

    /**
     * Change how many members a per-member plan (Team) pays for. PayFast charges the new amount from the next
     * payment. Fewer members than the client has, or than are included, is refused.
     */
    public function changeMembers(Subscription $subscription, int $members, int $peopleNow): void
    {
        $plan = $subscription->plan;

        if (! $plan->chargesPerMember()) {
            throw new InvalidArgumentException("{$plan->name} is not bought per member.");
        }

        if ($members < max($plan->included_members, $peopleNow)) {
            throw new InvalidArgumentException('Pay for at least '.max($plan->included_members, $peopleNow).' members: the people you have now, and pending invitations.');
        }

        $amount = $plan->priceCents($subscription->billing_period, $members);

        if ($subscription->isPayFast() && $subscription->payfast_token && $amount !== $subscription->amount_cents) {
            $this->payFast->updateAmount($subscription->payfast_token, $amount);
        }

        $subscription->forceFill(['members' => $members, 'amount_cents' => $amount])->save();
    }

    /**
     * A platform administrator sets the client's plan by hand (ADR-33). The live subscription ends (PayFast stops
     * charging it); Free means no subscription. A plan set by hand has no end date.
     */
    public function setManually(Client $client, Plan $plan, int $members, User $admin): ?Subscription
    {
        $subscription = DB::transaction(function () use ($client, $plan, $members, $admin): ?Subscription {
            $this->endLive($client, null);

            if ($plan->isFree()) {
                return null;
            }

            $subscription = new Subscription;
            $subscription->forceFill([
                'client_id' => $client->getKey(),
                'plan_id' => $plan->getKey(),
                'billing_period' => BillingPeriod::Monthly,
                'members' => $plan->chargesPerMember() ? max($plan->included_members, $members) : 1,
                'amount_cents' => 0,
                'status' => SubscriptionStatus::Active,
                'provider' => Subscription::PROVIDER_MANUAL,
                'created_by' => $admin->getKey(),
            ])->save();

            Log::info('billing.plan_set_manually', ['client_id' => $client->getKey(), 'plan' => $plan->code, 'by' => $admin->getKey()]);

            return $subscription;
        });

        $this->tellIfOverLimits($client->getKey());

        return $subscription;
    }

    /**
     * The daily checks (`i2wt:billing`): a period that ended without a payment starts the grace period; a grace
     * period that ended makes the subscription read-only; a cancelled subscription ends with its period; checkouts
     * PayFast never confirmed are dropped. Choices of what to keep are cleared for clients back within their limits, so
     * an old choice doesn't apply to a later downgrade, and clients still waiting for a choice are counted (ADR-34).
     *
     * @return array{overdue: int, read_only: int, ended: int, dropped: int, cleared: int, need_choice: int}
     */
    public function runDaily(): array
    {
        $counts = ['overdue' => 0, 'read_only' => 0, 'ended' => 0, 'dropped' => 0, 'cleared' => 0, 'need_choice' => 0];
        $base = fn () => Subscription::query()->withoutGlobalScopes();

        foreach ($base()->where('status', SubscriptionStatus::Active)->whereNull('cancelled_at')->where('provider', Subscription::PROVIDER_PAYFAST)->where('current_period_ends_at', '<', now()->subDays(self::RENEWAL_LEEWAY_DAYS))->get() as $subscription) {
            $this->failed($subscription);
            $counts['overdue']++;
        }

        foreach ($base()->where('status', SubscriptionStatus::PastDue)->where('grace_ends_at', '<=', now())->get() as $subscription) {
            $subscription->forceFill(['status' => SubscriptionStatus::ReadOnly])->save();
            $this->tellAdministrators($subscription->client_id, 'Your i2wT plan is read-only', [
                "We still haven't received payment for {$subscription->plan->name}, so your boards are now read-only.",
                'Everything is still there to see. Pay on the Plan page to make changes again.',
            ]);
            $counts['read_only']++;
        }

        foreach ($base()->live()->whereNotNull('cancelled_at')->where('current_period_ends_at', '<=', now())->get() as $subscription) {
            $subscription->forceFill(['status' => SubscriptionStatus::Cancelled])->save();
            $this->tellIfOverLimits($subscription->client_id);
            $counts['ended']++;
        }

        $counts['dropped'] = $base()->where('status', SubscriptionStatus::Pending)->where('created_at', '<', now()->subDays(self::PENDING_DAYS))
            ->update(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now()]);

        foreach (Client::query()->lazyById() as $client) {
            $limits = new PlanLimits;

            if ($limits->isOverLimits($client)) {
                $counts['need_choice'] += $limits->needsNomination($client) ? 1 : 0;
            } elseif ($client->plan_nominated_at !== null) {
                $this->clearNomination($client);
                $counts['cleared']++;
            }
        }

        return $counts;
    }

    /**
     * A platform administrator lets the client change what it keeps before the 30 days are up (ADR-34). What it
     * keeps now stays in force until then.
     */
    public function allowNewNomination(Client $client, User $admin): void
    {
        if ($client->plan_nominated_at === null) {
            return;
        }

        $client->forceFill(['plan_nominated_at' => now()->subDays(PlanLimits::NOMINATION_DAYS)])->save();

        Log::info('billing.nomination_wait_cleared', ['client_id' => $client->getKey(), 'by' => $admin->getKey()]);
    }

    /**
     * Forget what the client chose to keep, once it is back within its limits (ADR-34).
     */
    private function clearNomination(Client $client): void
    {
        DB::transaction(function () use ($client): void {
            Board::query()->withoutGlobalScopes()->where('client_id', $client->getKey())->update(['kept_at' => null]);
            $client->memberships()->update(['kept_at' => null]);
            $client->forceFill(['plan_nominated_at' => null])->save();
        });
    }

    private function paid(Subscription $subscription, string $token): string
    {
        if ($subscription->status === SubscriptionStatus::Cancelled) {
            Log::warning('billing.payment_for_cancelled_subscription', ['subscription_id' => $subscription->getKey()]);

            return 'cancelled';
        }

        $first = $subscription->status === SubscriptionStatus::Pending;

        if ($first) {
            $this->endLive(Client::query()->findOrFail($subscription->client_id), $subscription);
        }

        $subscription->forceFill([
            'status' => SubscriptionStatus::Active,
            'payfast_token' => $token !== '' ? $token : $subscription->payfast_token,
            'current_period_ends_at' => $subscription->billing_period->after(now()),
            'grace_ends_at' => null,
        ])->save();

        return $first ? 'activated' : 'renewed';
    }

    private function failed(Subscription $subscription): string
    {
        if ($subscription->status !== SubscriptionStatus::Active) {
            return 'recorded';
        }

        $subscription->forceFill(['status' => SubscriptionStatus::PastDue, 'grace_ends_at' => now()->addDays(self::GRACE_DAYS)])->save();
        $this->tellAdministrators($subscription->client_id, 'Payment for your i2wT plan failed', [
            "PayFast couldn't take payment for {$subscription->plan->name}.",
            'Everything keeps working until '.$subscription->grace_ends_at->format('j F Y').'. After that your boards become read-only until the plan is paid.',
        ]);

        return 'past_due';
    }

    private function cancelledAtPayFast(Subscription $subscription): string
    {
        // Cancelled on our Plan page: it runs to the end of the period already paid (runDaily ends it).
        if ($subscription->cancelled_at !== null) {
            return 'recorded';
        }

        $subscription->forceFill(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now()])->save();
        $this->tellIfOverLimits($subscription->client_id);

        return 'cancelled';
    }

    /**
     * End the client's live subscriptions other than $keep, and stop PayFast charging them. A failed cancel at PayFast
     * is logged for an administrator to finish; it doesn't stop the change.
     */
    private function endLive(Client $client, ?Subscription $keep): void
    {
        $live = $client->subscriptions()->withoutGlobalScopes()->where('client_id', $client->getKey())->live()
            ->when($keep, fn ($query) => $query->whereKeyNot($keep->getKey()))
            ->get();

        foreach ($live as $subscription) {
            if ($subscription->payfast_token) {
                try {
                    $this->payFast->cancel($subscription->payfast_token);
                } catch (Throwable $exception) {
                    Log::error('billing.payfast_cancel_failed', ['subscription_id' => $subscription->getKey(), 'error' => $exception->getMessage()]);
                }
            }

            $subscription->forceFill(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now()])->save();
        }
    }

    /**
     * After the plan drops, tell the client's administrators if the client is now over its limits without a choice
     * of what to keep (ADR-34).
     */
    private function tellIfOverLimits(string $clientId): void
    {
        $client = Client::query()->find($clientId);
        $limits = new PlanLimits;

        if ($client === null || ! $limits->needsNomination($client)) {
            return;
        }

        $this->tellAdministrators($clientId, 'Choose what to keep on your i2wT plan', [
            $limits->nominationMessage($client),
            'Until an administrator chooses which boards and members to keep, every board is read-only. Nothing is deleted.',
            'Choose what to keep on the Plan page, or move to a bigger plan to keep everything.',
        ]);
    }

    /**
     * Email the client's administrators about billing.
     *
     * @param  list<string>  $lines
     */
    private function tellAdministrators(string $clientId, string $subject, array $lines): void
    {
        $client = Client::query()->find($clientId);

        if ($client === null) {
            return;
        }

        $client->memberships()->where('role', Role::Admin)->with('user')->get()
            ->each(fn ($membership) => Mail::to($membership->user)->queue(new BillingNoticeMail($client, $subject, $lines)));
    }
}

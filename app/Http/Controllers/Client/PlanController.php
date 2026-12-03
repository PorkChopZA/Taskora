<?php

namespace App\Http\Controllers\Client;

use App\Billing\PayFast;
use App\Billing\PlanLimits;
use App\Billing\Subscriptions;
use App\Enums\BillingPeriod;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Throwable;

/**
 * A client's plan (ADR-33), for its administrators: the plan and its usage, buying or changing a plan through PayFast,
 * Team member counts, cancelling, and payments received. A checkout only changes the plan once PayFast's
 * notification confirms the payment (PayFastNotificationController).
 */
class PlanController extends Controller
{
    public function show(Client $client, PlanLimits $limits, PayFast $payFast): View
    {
        return view('client.plan.show', [
            'client' => $client,
            'plan' => $limits->planFor($client),
            'subscription' => $limits->subscriptionFor($client),
            'pending' => $client->subscriptions()->where('status', SubscriptionStatus::Pending)->with('plan')->latest()->first(),
            'plans' => Plan::query()->ordered()->get(),
            'periods' => BillingPeriod::cases(),
            'boards' => $limits->boardCount($client),
            'maxBoards' => $limits->maxBoards($client),
            'people' => $limits->peopleCount($client),
            'capacity' => $limits->memberCapacity($client),
            'overLimits' => $limits->isOverLimits($client),
            'needsNomination' => $limits->needsNomination($client),
            'payments' => $client->payments()->with('subscription.plan')->latest('received_at')->limit(12)->get(),
            'checkoutAvailable' => $payFast->isConfigured(),
        ]);
    }

    /**
     * Start a PayFast checkout: a pending subscription, then a page that posts the signed form to PayFast.
     */
    public function checkout(Request $request, Client $client, Subscriptions $subscriptions, PayFast $payFast): View|RedirectResponse
    {
        $validated = $request->validate([
            'plan' => ['required', Rule::exists('plans', 'code')],
            'period' => ['required', Rule::enum(BillingPeriod::class)],
            'members' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        $plan = Plan::query()->where('code', $validated['plan'])->firstOrFail();
        $period = BillingPeriod::from($validated['period']);

        if (! $payFast->isConfigured()) {
            return back()->withErrors(['plan' => 'Online payment isn\'t set up yet. Please contact support to change your plan.']);
        }

        try {
            $subscription = $subscriptions->startCheckout($client, $plan, $period, (int) ($validated['members'] ?? 1), $request->user());
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['plan' => $exception->getMessage()]);
        }

        return view('client.plan.checkout', [
            'client' => $client,
            'subscription' => $subscription->load('plan'),
            'processUrl' => $payFast->processUrl(),
            'fields' => $payFast->checkoutFields(
                $subscription,
                $request->user(),
                config('app.name')." {$plan->name} ({$period->label()}) for {$client->name}",
                route('client.plan.return', $client),
                route('client.plan.cancelled', $client),
                route('payfast.notify'),
            ),
        ]);
    }

    /**
     * Back from PayFast after paying. The plan changes when PayFast's notification arrives, usually within a minute.
     */
    public function paid(Client $client): RedirectResponse
    {
        return redirect()->route('client.plan.show', $client)
            ->with('status', 'Thank you. Your plan changes as soon as PayFast confirms the payment, usually within a minute. Refresh this page to see it.');
    }

    /**
     * Back from PayFast without paying.
     */
    public function abandoned(Client $client): RedirectResponse
    {
        $client->subscriptions()->where('status', SubscriptionStatus::Pending)->update(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now()]);

        return redirect()->route('client.plan.show', $client)->with('status', 'Checkout cancelled. Your plan hasn\'t changed.');
    }

    /**
     * Change how many members Team pays for. PayFast charges the new amount from the next payment.
     */
    public function members(Request $request, Client $client, PlanLimits $limits, Subscriptions $subscriptions): RedirectResponse
    {
        $validated = $request->validate(['members' => ['required', 'integer', 'min:1', 'max:1000']]);
        $subscription = $limits->subscriptionFor($client);
        abort_if($subscription === null || $subscription->isEnding(), 404);

        try {
            $subscriptions->changeMembers($subscription, (int) $validated['members'], $limits->peopleCount($client));
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['members' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['members' => 'PayFast didn\'t accept the change. Nothing was changed; please try again later.']);
        }

        return redirect()->route('client.plan.show', $client)->with('status', "{$client->name} now pays for {$validated['members']} members.");
    }

    /**
     * Cancel the plan: PayFast stops charging, and the plan runs to the end of the period already paid.
     */
    public function cancel(Client $client, PlanLimits $limits, Subscriptions $subscriptions): RedirectResponse
    {
        $subscription = $limits->subscriptionFor($client);
        abort_if($subscription === null || $subscription->isEnding(), 404);

        try {
            $subscriptions->cancel($subscription);
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['plan' => 'PayFast didn\'t accept the cancellation. Nothing was changed; please try again later or contact support.']);
        }

        $until = $subscription->fresh()->isLive() ? ' It stays active until '.$subscription->current_period_ends_at->format('j F Y').'.' : '';

        return redirect()->route('client.plan.show', $client)->with('status', "Your {$subscription->plan->name} plan is cancelled.{$until} After that, {$client->name} is on Free. Nothing is deleted.");
    }
}

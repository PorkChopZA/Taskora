<?php

namespace App\Http\Controllers\Admin;

use App\Billing\PlanLimits;
use App\Billing\Subscriptions;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Every client's plan for platform administrators (ADR-33), and setting a plan by hand: for clients who pay another
 * way, or to fix one. Setting a plan ends the live subscription and stops PayFast charging it. Also shows which
 * clients are over their plan's limits, and lets one change what it keeps before its 30 days are up (ADR-34).
 */
class BillingController extends Controller
{
    public const PER_PAGE = 25;

    public function index(PlanLimits $limits): View
    {
        $clients = Client::query()->orderBy('name')->paginate(self::PER_PAGE);
        $subscriptions = Subscription::query()->withoutGlobalScopes()->live()->with('plan')
            ->whereIn('client_id', $clients->getCollection()->modelKeys())
            ->get()
            ->keyBy('client_id');

        return view('admin.billing.index', [
            'clients' => $clients,
            'limits' => $limits,
            'subscriptions' => $subscriptions,
            'plans' => Plan::query()->ordered()->get(),
        ]);
    }

    public function update(Request $request, Client $client, Subscriptions $subscriptions): RedirectResponse
    {
        $validated = $request->validate([
            'plan' => ['required', Rule::exists('plans', 'code')],
            'members' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        $plan = Plan::query()->where('code', $validated['plan'])->firstOrFail();
        $subscriptions->setManually($client, $plan, (int) ($validated['members'] ?? 1), $request->user());

        return back()->with('status', "{$client->name} is now on {$plan->name}.");
    }

    /**
     * Let the client change what it keeps now, instead of waiting out the 30 days (ADR-34).
     */
    public function allowNewNomination(Request $request, Client $client, Subscriptions $subscriptions): RedirectResponse
    {
        $subscriptions->allowNewNomination($client, $request->user());

        return back()->with('status', "{$client->name} can choose what to keep again.");
    }
}

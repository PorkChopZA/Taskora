<?php

namespace App\Http\Controllers\Admin;

use App\Billing\PlanLimits;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ClientRequest;
use App\Models\Client;
use App\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Platform administration of clients (plan Phase 1, ADR-5).
 */
class ClientController extends Controller
{
    public const PER_PAGE = 25;

    public function index(): View
    {
        return view('admin.clients.index', [
            'clients' => Client::query()->orderBy('name')->paginate(self::PER_PAGE),
        ]);
    }

    public function create(): View
    {
        return view('admin.clients.create', ['client' => new Client]);
    }

    public function store(ClientRequest $request): RedirectResponse
    {
        $client = new Client($request->validated());
        $client->forceFill(['created_by' => $request->user()->getKey()])->save();

        return redirect()
            ->route('admin.clients.edit', $client)
            ->with('status', "Created {$client->name}.");
    }

    public function edit(Client $client, PlanLimits $limits): View
    {
        return view('admin.clients.edit', [
            'client' => $client,
            'subscription' => $limits->subscriptionFor($client)?->load('plan'),
            'plan' => $limits->planFor($client),
            'plans' => Plan::query()->ordered()->get(),
            'boardCount' => $limits->boardCount($client),
            'maxBoards' => $limits->maxBoards($client),
            'peopleCount' => $limits->peopleCount($client),
            'memberCapacity' => $limits->memberCapacity($client),
            'administrators' => $client->memberships()->where('role', Role::Admin)->with('user')->get()->sortBy('user.name')->values(),
            'invitations' => $client->invitations()->open()->latest()->get(),
        ]);
    }

    public function update(ClientRequest $request, Client $client): RedirectResponse
    {
        $client->update($request->validated());

        return redirect()
            ->route('admin.clients.edit', $client)
            ->with('status', "Saved {$client->name}.");
    }
}

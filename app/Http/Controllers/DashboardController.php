<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\IncomingCardsController as AdminIncomingCardsController;
use App\Models\Card;
use App\Models\Client;
use App\Models\Membership;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The client switcher (plan Phase 2): lists the clients the user belongs to. Someone in exactly one
 * active client goes straight to it. Platform administrators also get the incoming cards chart for every
 * customer, with the activity on their cards (Admin\IncomingCardsController), and how many open cards each
 * customer has.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        $memberships = $user->memberships()
            ->whereHas('client')
            ->with('client')
            ->get()
            ->sortBy(fn (Membership $membership): string => mb_strtolower($membership->client->name))
            ->values();

        $activeMemberships = $memberships->reject(fn (Membership $membership): bool => $membership->client->isSuspended());

        if (! $user->is_platform_admin && $memberships->count() === 1 && $activeMemberships->count() === 1) {
            return redirect()->route('client.home', $activeMemberships->first()->client);
        }

        return view('dashboard', [
            'memberships' => $memberships,
            'incomingCards' => $user->can('manage-clients') ? AdminIncomingCardsController::chart($request) : null,
            'openCardsPerCustomer' => $user->can('manage-clients') ? $this->openCardsPerCustomer() : null,
        ]);
    }

    /**
     * Every customer with its open cards, most first, then by name: cards that aren't archived, on an active
     * swimlane of an active board, and not in the board's Done swimlane (ADR-29), as on the Overview. Deleted
     * customers are left out; suspended ones are kept. One query for all the customers together.
     *
     * @return list<array{label: string, count: int}>
     */
    private function openCardsPerCustomer(): array
    {
        $counts = Card::query()
            ->withoutGlobalScopes()
            ->active()
            ->notDone()
            ->whereHas('board', fn (Builder $board) => $board->withoutGlobalScopes()->active())
            ->whereHas('swimlane', fn (Builder $swimlane) => $swimlane->withoutGlobalScopes()->active())
            ->selectRaw('client_id, count(*) as aggregate')
            ->groupBy('client_id')
            ->pluck('aggregate', 'client_id');

        return Client::query()->get()
            ->map(fn (Client $client): array => ['label' => $client->name, 'count' => (int) ($counts[$client->getKey()] ?? 0)])
            ->sortBy([['count', 'desc'], fn (array $a, array $b): int => strcasecmp($a['label'], $b['label'])])
            ->values()
            ->all();
    }
}

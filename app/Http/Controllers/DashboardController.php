<?php

namespace App\Http\Controllers;

use App\Models\Membership;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The client switcher (plan Phase 2): lists the clients the user belongs to. Someone in exactly one
 * active client goes straight to it.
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

        return view('dashboard', ['memberships' => $memberships]);
    }
}

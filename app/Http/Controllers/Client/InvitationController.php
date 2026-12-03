<?php

namespace App\Http\Controllers\Client;

use App\Billing\PlanLimits;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Client\InvitationRequest;
use App\Models\Client;
use App\Models\Invitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Client administrators invite people, resend invitations and revoke them (ADR-6). An invitation carries the boards
 * the person will have access to (ADR-30), and a resent one keeps them.
 */
class InvitationController extends Controller
{
    public function store(InvitationRequest $request, Client $client, PlanLimits $limits): RedirectResponse
    {
        // Plan limits (ADR-33): an invitation holds a place, so it counts like a member.
        if (! $limits->canAddMember($client)) {
            return back()->withInput()->withErrors(['email' => $limits->memberLimitMessage($client)]);
        }

        $email = $request->validated('email');

        Invitation::send($client, $email, Role::from($request->validated('role')), $request->user(), $request->validated('boards', []));

        return redirect()
            ->route('client.members.index', $client)
            ->with('status', "Invitation sent to {$email}.");
    }

    public function resend(Request $request, Client $client, Invitation $invitation): RedirectResponse
    {
        abort_unless($invitation->isOpen(), 404);

        Invitation::send($client, $invitation->email, $invitation->role, $request->user(), $invitation->boards()->pluck('boards.id')->all());

        return redirect()
            ->route('client.members.index', $client)
            ->with('status', "Sent a new invitation to {$invitation->email}. The earlier link no longer works.");
    }

    public function destroy(Client $client, Invitation $invitation): RedirectResponse
    {
        if ($invitation->isOpen()) {
            $invitation->forceFill(['revoked_at' => now()])->save();
        }

        return redirect()
            ->route('client.members.index', $client)
            ->with('status', "Revoked the invitation for {$invitation->email}.");
    }
}

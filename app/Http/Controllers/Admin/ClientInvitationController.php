<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Invitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Platform administrators invite a client's administrator (plan Phase 2, ADR-6). Sending again to the
 * same email revokes the earlier link.
 */
class ClientInvitationController extends Controller
{
    public function store(Request $request, Client $client): RedirectResponse
    {
        $request->merge(['email' => $request->string('email')->trim()->lower()->toString()]);

        $validated = $request->validateWithBag('invitation', [
            'email' => [
                'required', 'string', 'email', 'max:255',
                Rule::notIn($client->memberships()->where('role', Role::Admin)->with('user')->get()->map(fn ($membership) => mb_strtolower($membership->user->email))->all()),
            ],
        ], ['email.not_in' => 'That person is already an administrator of this client.']);

        Invitation::send($client, $validated['email'], Role::Admin, $request->user());

        return redirect()
            ->route('admin.clients.edit', $client)
            ->with('status', "Invitation sent to {$validated['email']}.");
    }

    public function destroy(Client $client, Invitation $invitation): RedirectResponse
    {
        if ($invitation->isOpen()) {
            $invitation->forceFill(['revoked_at' => now()])->save();
        }

        return redirect()
            ->route('admin.clients.edit', $client)
            ->with('status', "Revoked the invitation for {$invitation->email}.");
    }
}

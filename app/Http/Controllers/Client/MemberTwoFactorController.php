<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Mail\TwoFactorResetMail;
use App\Models\Client;
use App\Models\Membership;
use App\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;

/**
 * Two-factor sign-in for a client's members (ADR-37), on the Members page: require it of everyone, and reset a
 * member's so they set it up again at their next sign-in. Client administrators and platform administrators
 * (manage-members); resetting also needs the reset-two-factor gate.
 */
class MemberTwoFactorController extends Controller
{
    public function update(Request $request, Client $client): RedirectResponse
    {
        $requires = $request->boolean('requires_two_factor');
        $client->forceFill(['requires_two_factor' => $requires])->save();

        return redirect()
            ->route('client.members.index', $client)
            ->with('status', $requires
                ? "Everyone in {$client->name} must now use two-factor authentication. Members without it will set it up when they next open a page."
                : "Two-factor authentication is no longer required for {$client->name}'s members. Administrators must still use it.");
    }

    public function destroy(Request $request, Client $client, Membership $membership, TwoFactor $twoFactor): RedirectResponse
    {
        Gate::authorize('reset-two-factor', $membership);

        $member = $membership->user;
        $twoFactor->reset($member, $request->user());

        Mail::to($member)->queue(new TwoFactorResetMail($member, $request->user(), $client));

        $nextStep = $member->mustUseTwoFactor() ? 'They will set it up again when they next sign in.' : 'They can set it up again from their Account page.';

        return redirect()
            ->route('client.members.index', $client)
            ->with('status', "Reset two-factor authentication for {$member->name} and signed them out. {$nextStep}");
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Requests\AcceptInvitationRequest;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The emailed invitation link (ADR-6). Unknown, used, revoked and expired links, and links to suspended
 * or deleted clients, all get the same "no longer valid" page, so the page reveals nothing about them.
 */
class InvitationAcceptanceController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        $invitation = $this->usableInvitation($token);

        if ($invitation === null) {
            return $this->invalid();
        }

        $user = $request->user();

        if ($user !== null) {
            $state = $invitation->isFor($user) ? 'accept' : 'wrong-account';
        } elseif ($this->accountFor($invitation) !== null) {
            $state = 'sign-in';
            $request->session()->put('url.intended', $request->fullUrl());
        } else {
            $state = 'register';
        }

        return response()->view('invitations.show', [
            'invitation' => $invitation,
            'token' => $token,
            'state' => $state,
        ]);
    }

    public function store(AcceptInvitationRequest $request, string $token): Response|RedirectResponse
    {
        $invitation = $this->usableInvitation($token);

        if ($invitation === null) {
            return $this->invalid();
        }

        $user = $request->user();

        if ($user !== null && ! $invitation->isFor($user)) {
            return redirect()->route('invitations.show', $token);
        }

        if ($user === null && $this->accountFor($invitation) !== null) {
            $request->session()->put('url.intended', route('invitations.show', $token));

            return redirect()->route('login');
        }

        // If the invitation stops being usable mid-way (for example a second click), the exception rolls back
        // any account created here and shows the "no longer valid" page.
        $user = DB::transaction(function () use ($request, $invitation, $user): User {
            $user ??= $this->register($invitation, $request->validated('name'), $request->validated('password'));

            if ($invitation->accept($user) === null) {
                throw new HttpResponseException($this->invalid());
            }

            return $user;
        });

        if (! Auth::check()) {
            Auth::login($user);
            $request->session()->regenerate();
        }

        return redirect()
            ->route('client.home', $invitation->client)
            ->with('status', "Welcome to {$invitation->client->name}.");
    }

    private function usableInvitation(string $token): ?Invitation
    {
        $invitation = Invitation::findByToken($token);

        if ($invitation === null || ! $invitation->isOpen()) {
            return null;
        }

        $client = $invitation->client;

        return $client === null || $client->isSuspended() ? null : $invitation;
    }

    private function accountFor(Invitation $invitation): ?User
    {
        return User::query()->whereRaw('lower(email) = ?', [$invitation->email])->first();
    }

    private function register(Invitation $invitation, string $name, string $password): User
    {
        $user = new User(['name' => $name, 'email' => $invitation->email, 'password' => $password]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    private function invalid(): Response
    {
        return response()->view('invitations.invalid', [], 404);
    }
}

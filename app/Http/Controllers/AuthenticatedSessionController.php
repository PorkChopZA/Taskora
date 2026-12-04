<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Support\PendingTwoFactorSignIn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Show the sign-in form.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Sign in and continue to the page the user asked for, or ask for the second factor first (ADR-37).
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        if (PendingTwoFactorSignIn::startOrSignIn($request, $request->authenticate(), $request->boolean('remember'))) {
            return redirect()->route('two-factor.challenge');
        }

        return redirect()->intended(route('dashboard'));
    }

    /**
     * Sign out and end the session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}

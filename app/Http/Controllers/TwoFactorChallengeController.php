<?php

namespace App\Http\Controllers;

use App\Support\PendingTwoFactorSignIn;
use App\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The second step of signing in (ADR-37): a code from the authenticator app, or one of the recovery codes.
 * 5 wrong tries a minute per pending user and IP.
 */
class TwoFactorChallengeController extends Controller
{
    public const MAX_ATTEMPTS = 5;

    public function create(Request $request): View|RedirectResponse
    {
        if (PendingTwoFactorSignIn::user($request) === null) {
            return $this->startAgain($request);
        }

        return view('auth.two-factor-challenge');
    }

    public function store(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $user = PendingTwoFactorSignIn::user($request);

        if ($user === null) {
            return $this->startAgain($request);
        }

        $validated = $request->validate([
            'code' => ['nullable', 'required_without:recovery_code', 'string', 'max:20'],
            'recovery_code' => ['nullable', 'required_without:code', 'string', 'max:40'],
        ], [
            'code.required_without' => 'Enter the 6-digit code from your authenticator app.',
            'recovery_code.required_without' => 'Enter one of your recovery codes.',
        ]);

        $field = filled($validated['recovery_code'] ?? null) ? 'recovery_code' : 'code';
        $throttleKey = 'two-factor|'.$user->getKey().'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                $field => __('auth.throttle', ['seconds' => RateLimiter::availableIn($throttleKey)]),
            ]);
        }

        $passed = $field === 'recovery_code'
            ? $twoFactor->useRecoveryCode($user, $validated['recovery_code'])
            : $twoFactor->verifyCode($user, $validated['code']);

        if (! $passed) {
            RateLimiter::hit($throttleKey);

            throw ValidationException::withMessages([
                $field => $field === 'recovery_code' ? 'That recovery code is not right, or has been used.' : 'That code is not right. Wait for a new one and try again.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        PendingTwoFactorSignIn::complete($request, $user);

        $redirect = redirect()->intended(route('dashboard'));

        if ($field === 'recovery_code') {
            $left = count($user->fresh()->two_factor_recovery_codes ?? []);

            return $redirect->with('status', "You signed in with a recovery code. You have {$left} left; make new ones on your Account page.");
        }

        return $redirect;
    }

    private function startAgain(Request $request): RedirectResponse
    {
        PendingTwoFactorSignIn::forget($request);

        return redirect()->route('login')->withErrors(['email' => 'Your sign-in timed out. Sign in again.']);
    }
}

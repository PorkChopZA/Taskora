<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * A sign-in waiting for its second factor (ADR-37). After the password (or a password reset) is right, a user with
 * two-factor sign-in on is not signed in yet: who they are and "remember me" wait in the session for 5 minutes
 * while the challenge page asks for a code.
 */
class PendingTwoFactorSignIn
{
    public const EXPIRES_AFTER_MINUTES = 5;

    private const SESSION_KEY = 'two_factor_sign_in';

    /**
     * Sign the user in now, or, when they have two-factor sign-in on, hold the sign-in for the challenge page.
     * Returns whether a challenge is needed.
     */
    public static function startOrSignIn(Request $request, User $user, bool $remember): bool
    {
        if (! $user->hasTwoFactorEnabled()) {
            Auth::login($user, $remember);
            $request->session()->regenerate();

            return false;
        }

        $request->session()->put(self::SESSION_KEY, [
            'user_id' => $user->getKey(),
            'remember' => $remember,
            'expires_at' => now()->addMinutes(self::EXPIRES_AFTER_MINUTES)->getTimestamp(),
        ]);

        return true;
    }

    /**
     * The user waiting for the challenge, or null when there is none or it has expired.
     */
    public static function user(Request $request): ?User
    {
        $pending = $request->session()->get(self::SESSION_KEY);

        if (! is_array($pending) || ($pending['expires_at'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        $user = User::find($pending['user_id'] ?? null);

        return $user?->hasTwoFactorEnabled() ? $user : null;
    }

    /**
     * Finish the sign-in after a right code.
     */
    public static function complete(Request $request, User $user): void
    {
        $remember = (bool) ($request->session()->get(self::SESSION_KEY)['remember'] ?? false);
        self::forget($request);

        Auth::login($user, $remember);
        $request->session()->regenerate();
    }

    public static function forget(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }
}

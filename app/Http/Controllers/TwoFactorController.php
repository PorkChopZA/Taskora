<?php

namespace App\Http\Controllers;

use App\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Your own two-factor sign-in (ADR-37, ADR-40): set it up with an authenticator app, make new recovery codes, or
 * clear it to move to a new app. Starting setup and new codes ask for your password again; clearing also asks for a
 * code from the app or a recovery code.
 * EnsureTwoFactorIsEnabled sends users who must have it here until it is on.
 */
class TwoFactorController extends Controller
{
    public function show(Request $request, TwoFactor $twoFactor): View
    {
        $user = $request->user();
        $settingUp = $user->two_factor_secret !== null && ! $user->hasTwoFactorEnabled();

        return view('account.two-factor', [
            'user' => $user,
            'required' => $user->mustUseTwoFactor(),
            'settingUp' => $settingUp,
            'qrCode' => $settingUp ? $twoFactor->qrCodeSvg($user) : null,
            'secret' => $settingUp ? $user->two_factor_secret : null,
            'recoveryCodes' => $request->session()->get('two_factor_recovery_codes'),
            'recoveryCodesLeft' => count($user->two_factor_recovery_codes ?? []),
        ]);
    }

    /**
     * Start setting up: a new secret for the user's app to scan.
     */
    public function store(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $this->confirmPassword($request);

        if ($request->user()->hasTwoFactorEnabled()) {
            return redirect()->route('account.two-factor.show');
        }

        $twoFactor->begin($request->user());

        return redirect()->route('account.two-factor.show');
    }

    /**
     * Finish setting up with a code from the app; shows the recovery codes once.
     */
    public function confirm(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $validated = $request->validate(['code' => ['required', 'string', 'max:20']], [
            'code.required' => 'Enter the 6-digit code from your authenticator app.',
        ]);

        $codes = $twoFactor->confirm($request->user(), $validated['code']);

        if ($codes === null) {
            throw ValidationException::withMessages(['code' => 'That code is not right. Check the app shows '.config('app.name').' and try the newest code.']);
        }

        return redirect()
            ->route('account.two-factor.show')
            ->with('status', 'Two-factor authentication is on. Save your recovery codes somewhere safe.')
            ->with('two_factor_recovery_codes', $codes);
    }

    /**
     * New recovery codes in place of the old ones.
     */
    public function recoveryCodes(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $this->confirmPassword($request, 'recoveryCodes');

        abort_unless($request->user()->hasTwoFactorEnabled(), 404);

        return redirect()
            ->route('account.two-factor.show')
            ->with('status', 'New recovery codes made. The old ones no longer work.')
            ->with('two_factor_recovery_codes', $twoFactor->replaceRecoveryCodes($request->user()));
    }

    /**
     * Clear it (ADR-40), or cancel a setup that wasn't finished. Clearing needs the password and a code from the
     * app or a recovery code, so a stolen session and password can't swap in someone else's app. A user who must
     * have it goes straight into setting up a new app; EnsureTwoFactorIsEnabled keeps them there until it is done.
     */
    public function destroy(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $user = $request->user();

        if (! $user->hasTwoFactorEnabled()) {
            $twoFactor->remove($user, $request->session()->getId());

            return redirect()->route('account.two-factor.show')->with('status', 'Setup cancelled.');
        }

        $this->confirmPassword($request, 'clear');
        $this->confirmSecondFactor($request, $twoFactor, 'clear');

        $twoFactor->remove($user, $request->session()->getId());
        Log::info('Two-factor authentication cleared by its user.', ['user_id' => $user->getKey()]);

        if ($user->mustUseTwoFactor()) {
            $twoFactor->begin($user);

            return redirect()
                ->route('account.two-factor.show')
                ->with('status', 'Two-factor authentication is cleared and other devices have been signed out. Your role or your organisation requires it, so set up your authenticator app again to continue.');
        }

        return redirect()
            ->route('account.two-factor.show')
            ->with('status', 'Two-factor authentication is cleared and other devices have been signed out. You can set it up again at any time.');
    }

    /**
     * A current code from the app, or one of the user's unused recovery codes (which is then used up).
     *
     * @throws ValidationException
     */
    private function confirmSecondFactor(Request $request, TwoFactor $twoFactor, string $errorBag): void
    {
        $validated = $request->validateWithBag($errorBag, ['two_factor_code' => ['required', 'string', 'max:40']], [
            'two_factor_code.required' => 'Enter a code from your authenticator app, or one of your recovery codes.',
        ]);

        $code = trim($validated['two_factor_code']);
        $isAppCode = preg_match('/^\d{6}$/', (string) preg_replace('/\s+/', '', $code)) === 1;
        $passed = $isAppCode
            ? $twoFactor->verifyCode($request->user(), $code)
            : $twoFactor->useRecoveryCode($request->user(), $code);

        if (! $passed) {
            throw ValidationException::withMessages([
                'two_factor_code' => $isAppCode ? 'That code is not right. Wait for a new one and try again.' : 'That recovery code is not right, or has been used.',
            ])->errorBag($errorBag);
        }
    }

    /**
     * @throws ValidationException
     */
    private function confirmPassword(Request $request, string $errorBag = 'default'): void
    {
        $request->validateWithBag($errorBag, ['current_password' => ['required', 'string', 'current_password']], [
            'current_password.required' => 'Enter your password.',
            'current_password.current_password' => 'That is not your password.',
        ]);
    }
}

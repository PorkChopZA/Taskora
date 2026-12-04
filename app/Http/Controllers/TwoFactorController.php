<?php

namespace App\Http\Controllers;

use App\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Your own two-factor sign-in (ADR-37): set it up with an authenticator app, make new recovery codes, or turn it
 * off when nothing requires it. Starting setup, new codes and turning it off ask for your password again.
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
     * Turn it off, or cancel a setup that wasn't finished. Refused when the user must have it.
     */
    public function destroy(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $user = $request->user();
        $wasOn = $user->hasTwoFactorEnabled();

        if ($wasOn) {
            $this->confirmPassword($request, 'disable');

            if ($user->mustUseTwoFactor()) {
                throw ValidationException::withMessages(['current_password' => 'You must keep two-factor authentication on: your role or your organisation requires it.'])->errorBag('disable');
            }
        }

        $twoFactor->remove($user, $request->session()->getId());

        return redirect()
            ->route('account.two-factor.show')
            ->with('status', $wasOn ? 'Two-factor authentication is off. Other devices have been signed out.' : 'Setup cancelled.');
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

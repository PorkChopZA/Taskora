<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/**
 * Choose a new password from an emailed reset link (ADR-9). A successful reset signs out every other
 * session for the user, then signs them in here.
 */
class NewPasswordController extends Controller
{
    public function create(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => $request->string('email')->toString()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => $request->string('email')->trim()->lower()->toString()]);
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::defaults()],
        ]);

        $resetUser = null;

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) use (&$resetUser): void {
                $user->forceFill(['password' => $password])->setRememberToken(Str::random(60));
                $user->save();

                DB::table(config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();

                event(new PasswordReset($user));
                $resetUser = $user;
            },
        );

        if ($status !== Password::PasswordReset || $resetUser === null) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'This reset link is invalid or has expired. Ask for a new one.']);
        }

        Auth::login($resetUser);
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('status', 'Your password has been changed.');
    }
}

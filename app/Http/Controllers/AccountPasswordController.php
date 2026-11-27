<?php

namespace App\Http\Controllers;

use App\Http\Requests\AccountPasswordRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Change your own password (ADR-9). Your other sessions are signed out; this one stays signed in.
 */
class AccountPasswordController extends Controller
{
    public function update(AccountPasswordRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->forceFill(['password' => $request->validated('password')])->setRememberToken(Str::random(60));
        $user->save();

        DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->where('id', '!=', $request->session()->getId())
            ->delete();

        $request->session()->regenerate();

        return redirect()->route('account.edit')->with('status', 'Your password has been changed. Other devices have been signed out.');
    }
}

<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

/**
 * "Forgot your password?" (ADR-9). The answer is the same whether or not the email has an account, and
 * whether or not a link was sent recently, so the form can't be used to find out who has an account.
 */
class PasswordResetLinkController extends Controller
{
    public const SENT_MESSAGE = "If that email has an account, we've sent a link to reset its password. It works for 60 minutes.";

    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => $request->string('email')->trim()->lower()->toString()]);
        $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);

        Password::sendResetLink($request->only('email'));

        return back()->with('status', self::SENT_MESSAGE);
    }
}

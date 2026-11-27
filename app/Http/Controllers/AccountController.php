<?php

namespace App\Http\Controllers;

use App\Http\Requests\AccountRequest;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The signed-in user's Account page (ADR-9): name, time zone (ADR-10) and password.
 */
class AccountController extends Controller
{
    public function edit(Request $request): View
    {
        return view('account.edit', [
            'user' => $request->user(),
            'timezones' => collect(DateTimeZone::listIdentifiers())
                ->groupBy(fn (string $zone): string => str_contains($zone, '/') ? strstr($zone, '/', true) : 'Other'),
        ]);
    }

    public function update(AccountRequest $request): RedirectResponse
    {
        $request->user()->update($request->validated());

        return redirect()->route('account.edit')->with('status', 'Saved your details.');
    }
}

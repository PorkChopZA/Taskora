<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\RegisterRequest;
use App\Models\Client;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Self-service sign-up (ADR-35): a new account, its organisation on the Free plan, and the account as the
 * organisation's administrator.
 */
class RegisteredUserController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        $client = DB::transaction(function () use ($request): Client {
            $user = User::create($request->safe()->only(['name', 'email', 'password']));

            $client = new Client([
                'name' => $request->validated('organisation'),
                'slug' => Client::availableSlugFor($request->validated('organisation')),
            ]);
            $client->forceFill(['created_by' => $user->getKey()])->save();

            (new Membership)->forceFill([
                'client_id' => $client->getKey(),
                'user_id' => $user->getKey(),
                'role' => Role::Admin,
            ])->save();

            Auth::login($user);

            return $client;
        });

        $request->session()->regenerate();

        return redirect()
            ->route('client.home', $client)
            ->with('status', "Welcome to {$client->name}. You're on the Free plan.");
    }
}

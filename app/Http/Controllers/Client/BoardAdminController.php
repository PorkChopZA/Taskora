<?php

namespace App\Http\Controllers\Client;

use App\Billing\PlanLimits;
use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\Client;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Choose which members administer a board (ADR-17). Client administrators and platform administrators
 * only. Only members of the board's client can be added, and adding one gives them access to the board (ADR-30).
 */
class BoardAdminController extends Controller
{
    public function store(Request $request, Client $client, Board $board, PlanLimits $limits): RedirectResponse
    {
        Gate::authorize('manageAdmins', $board);

        $validated = $request->validate(['user_id' => ['required', 'uuid']]);

        $membership = $client->memberships()->where('user_id', $validated['user_id'])->with('user')->first();

        if ($membership === null) {
            throw ValidationException::withMessages(['user_id' => "Only members of {$client->name} can administer its boards."]);
        }

        $admin = $membership->user;

        if (in_array($admin->getKey(), $limits->unkeptMemberIds($client), true)) {
            throw ValidationException::withMessages(['user_id' => "{$admin->name} isn't kept on {$client->name}'s plan, so they can't administer boards."]);
        }

        if ($board->admins()->whereKey($admin->getKey())->exists()) {
            throw ValidationException::withMessages(['user_id' => "{$admin->name} already administers {$board->name}."]);
        }

        DB::transaction(function () use ($board, $client, $admin): void {
            $board->admins()->attach($admin->getKey(), ['client_id' => $client->getKey()]);
            $board->addMember($admin);
        });

        return redirect()
            ->to(route('client.boards.edit', ['board' => $board]).'#admins')
            ->with('status', "{$admin->name} now administers {$board->name}.");
    }

    public function destroy(Client $client, Board $board, User $admin): RedirectResponse
    {
        Gate::authorize('manageAdmins', $board);

        $board->admins()->detach($admin->getKey());

        return redirect()
            ->to(route('client.boards.edit', ['board' => $board]).'#admins')
            ->with('status', "{$admin->name} no longer administers {$board->name}.");
    }
}

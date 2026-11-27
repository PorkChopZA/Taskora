<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Client;
use Illuminate\Http\RedirectResponse;

/**
 * Suspend and restore a client (plan Phase 1). From Phase 2, members of a suspended client can't open
 * any of its pages; the tenant middleware enforces that.
 */
class ClientSuspensionController extends Controller
{
    public function store(Client $client): RedirectResponse
    {
        if (! $client->isSuspended()) {
            $client->forceFill(['suspended_at' => now()])->save();
        }

        return redirect()
            ->route('admin.clients.edit', $client)
            ->with('status', "Suspended {$client->name}.");
    }

    public function destroy(Client $client): RedirectResponse
    {
        $client->forceFill(['suspended_at' => null])->save();

        return redirect()
            ->route('admin.clients.edit', $client)
            ->with('status', "Restored {$client->name}.");
    }
}

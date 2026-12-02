<?php

namespace App\Http\Middleware;

use App\Models\Client;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tenant resolution (ADR-5). Runs on every `/{client}` route after the client is bound from its slug.
 * Non-members get 404, so other clients' slugs aren't confirmed. Members of a suspended client get the
 * suspended page, except on the Support pages: that is when they most need help (ADR-31). Platform
 * administrators may enter any client. While the request is handled, the client
 * is available as Client::current().
 */
class SetCurrentClient
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $client = $request->route('client');
        $user = $request->user();

        abort_unless($client instanceof Client && $user !== null, 404);

        if (! $user->is_platform_admin) {
            abort_if($user->roleIn($client) === null, 404);

            if ($client->isSuspended() && ! $request->routeIs('client.support.*')) {
                return response()->view('client.suspended', ['client' => $client], 403);
            }
        }

        // The key includes the binding field: for `{client:slug}` Laravel looks up `client:slug` (KN-6).
        URL::defaults(['client:slug' => $client->slug]);

        // Views render inside $next, so the current client is set for the whole page, then cleared so it
        // can't leak into a later request handled by the same process (BelongsToClient, ADR-5).
        app()->instance(Client::CURRENT, $client);

        try {
            return $next($request);
        } finally {
            app()->forgetInstance(Client::CURRENT);
        }
    }
}

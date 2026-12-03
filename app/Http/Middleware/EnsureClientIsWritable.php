<?php

namespace App\Http\Middleware;

use App\Billing\PlanLimits;
use App\Models\Client;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Read-only plans (ADR-33): after an unpaid subscription's grace period, a client's pages still open but nothing can
 * be changed, except what gets them out of it or helps them: the Plan page, Support, and managing members.
 */
class EnsureClientIsWritable
{
    /**
     * Client routes that work while read-only.
     *
     * @var list<string>
     */
    public const ALLOWED = ['client.plan.*', 'client.support.*', 'client.members.*', 'client.invitations.destroy'];

    public function __construct(private readonly PlanLimits $limits) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $client = $request->route('client');

        if ($request->isMethodSafe() || ! $client instanceof Client || $request->routeIs(...self::ALLOWED) || ! $this->limits->isReadOnly($client)) {
            return $next($request);
        }

        $message = "{$client->name}'s plan is read-only until it is paid. Open the Plan page to pay.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        return back()->withErrors(['plan' => $message]);
    }
}

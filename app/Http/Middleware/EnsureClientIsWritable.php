<?php

namespace App\Http\Middleware;

use App\Billing\PlanLimits;
use App\Models\Board;
use App\Models\Client;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Read-only plans. After an unpaid subscription's grace period (ADR-33), or while a client over its plan's limits
 * hasn't chosen what to keep (ADR-34), a client's pages still open but nothing can be changed. Over the limits with a
 * choice made, members who aren't kept can't change anything, and nobody can change a board that isn't kept. What
 * gets a client out of it, or helps them, stays open: the Plan pages (including choosing what to keep), Support, and
 * managing members. The policies refuse the same changes, so pages hide what can't be done; this is the safety net.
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

        if ($request->isMethodSafe() || ! $client instanceof Client || $request->routeIs(...self::ALLOWED)) {
            return $next($request);
        }

        $message = $this->refusal($request, $client);

        if ($message === null) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        return back()->withErrors(['plan' => $message]);
    }

    /**
     * Why the change is refused, or null when it may go ahead.
     */
    private function refusal(Request $request, Client $client): ?string
    {
        if ($this->limits->isReadOnly($client)) {
            return "{$client->name}'s plan is read-only until it is paid. Open the Plan page to pay.";
        }

        if (! $this->limits->isOverLimits($client)) {
            return null;
        }

        if ($this->limits->needsNomination($client)) {
            return $this->limits->nominationMessage($client).' Everything is read-only until an administrator chooses what to keep on the Plan page.';
        }

        if (! $this->limits->isMemberKept($client, $request->user())) {
            return $this->limits->nominationMessage($client).' Your access is read-only on this plan.';
        }

        $board = $request->route('board');

        if ($board instanceof Board && ! $board->isArchived() && ! $this->limits->isBoardKept($board)) {
            return "{$board->name} isn't kept on {$client->name}'s plan, so it's read-only.";
        }

        return null;
    }
}

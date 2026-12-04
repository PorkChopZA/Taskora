<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Users who must have two-factor sign-in (ADR-37: platform administrators, client administrators, and members of a
 * client that requires it) and haven't set it up can only reach the setup page and sign out until they do. Runs
 * on every web request, so it also catches someone made an administrator, or whose client started requiring it,
 * while they were signed in, and someone whose second factor an administrator reset.
 */
class EnsureTwoFactorIsEnabled
{
    /**
     * Routes a user who still has to set it up may use.
     *
     * @var list<string>
     */
    public const ALLOWED = ['account.two-factor.*', 'logout', 'invitations.*'];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $user->hasTwoFactorEnabled() || $request->routeIs(...self::ALLOWED) || ! $user->mustUseTwoFactor()) {
            return $next($request);
        }

        $message = 'Set up two-factor authentication to continue: your role or your organisation requires it.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        return redirect()->route('account.two-factor.show')->with('status', $message);
    }
}

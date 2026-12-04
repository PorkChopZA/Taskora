<?php

use App\Http\Middleware\EnsureTwoFactorIsEnabled;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Guests sign in at /login; signed-in users skip the landing page and sign-in (ADR-2, ADR-35).
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));

        // Users who must have two-factor sign-in set it up before anything else (ADR-37).
        $middleware->web(append: [EnsureTwoFactorIsEnabled::class]);

        // PayFast posts its notifications without a CSRF token (ADR-33); PayFast::refusalReason checks them instead.
        $middleware->validateCsrfTokens(except: ['payfast/notify']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

<?php

namespace Tests;

use App\Http\Middleware\EnsureTwoFactorIsEnabled;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Whether administrators without two-factor sign-in are sent to set it up (ADR-37). Off in most tests, which
     * act as administrators without a second factor; the two-factor tests turn it on.
     */
    protected bool $enforcesTwoFactor = false;

    /**
     * Render views without a Vite build, so tests don't depend on `npm run build`.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        if (! $this->enforcesTwoFactor) {
            $this->withoutMiddleware(EnsureTwoFactorIsEnabled::class);
        }
    }
}

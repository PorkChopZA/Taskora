<?php

namespace App\Providers;

use App\Enums\Report;
use App\Enums\Role;
use App\Models\Client;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Platform administration (ADR-6): only platform administrators create and manage clients.
        Gate::define('manage-clients', fn (User $user): bool => $user->is_platform_admin);

        // Client administration (ADR-6): the client's administrators, and platform administrators.
        Gate::define('manage-members', fn (User $user, Client $client): bool => $user->is_platform_admin || $user->roleIn($client) === Role::Admin);

        // Checklist templates shared by the client's boards (ADR-19): the same people as manage-members.
        Gate::define('manage-checklist-templates', fn (User $user, Client $client): bool => $user->is_platform_admin || $user->roleIn($client) === Role::Admin);

        // Resetting someone's two-factor sign-in (ADR-37): platform administrators for anyone but themselves; a client's
        // administrators for its members who belong to no other client and aren't platform administrators, so one
        // client's administrator can't weaken an account another client relies on.
        Gate::define('reset-two-factor', function (User $user, Membership $membership): bool {
            $member = $membership->user;

            if ($member->is($user)) {
                return false;
            }

            if ($user->is_platform_admin) {
                return true;
            }

            return $user->roleIn($membership->client) === Role::Admin
                && ! $member->is_platform_admin
                && $member->memberships()->count() === 1;
        });

        // Client reports (ADR-32): the client's and platform administrators, and members listed for the report.
        Gate::define('view-report', fn (User $user, Client $client, Report $report): bool => $user->canViewReport($client, $report));
    }
}

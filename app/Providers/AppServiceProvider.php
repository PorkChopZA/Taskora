<?php

namespace App\Providers;

use App\Enums\Report;
use App\Enums\Role;
use App\Models\Client;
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

        // Client reports (ADR-32): the client's and platform administrators, and members listed for the report.
        Gate::define('view-report', fn (User $user, Client $client, Report $report): bool => $user->canViewReport($client, $report));
    }
}

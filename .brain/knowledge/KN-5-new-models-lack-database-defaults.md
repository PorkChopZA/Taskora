# Knowledge: A freshly created model doesn't hold its database column defaults

- Date/time: 2026-11-27 19:39 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Tested

## Context
Phase 1 added the `manage-clients` gate, typed `fn (User $user): bool => $user->is_platform_admin`. `users.is_platform_admin` has a database default of `false` (Phase 0 migration).

## Finding
After `User::factory()->create()` (or `User::create()`) without `is_platform_admin`, the attribute on the in-memory model is `null`, not `false`. Eloquent doesn't read column defaults back after an insert. The gate then returned `null` and threw a `TypeError`, failing 12 tests that rendered the sidebar.

## Resolution or guidance
Declare the default on the model as well, in `protected $attributes` (done in `app/Models/User.php`). Do this for every column with a database default that code reads straight after creating a model, or call `->refresh()`.

## Applicability and limitations
Applies to any Eloquent model and any column default. Casts don't help, because a cast of `null` stays `null`.

## References
- `app/Models/User.php` (`$attributes`)
- `app/Providers/AppServiceProvider.php` (`manage-clients` gate)
- `tests/Feature/DashboardTest.php`, `tests/Feature/Admin/ClientControllerTest.php`

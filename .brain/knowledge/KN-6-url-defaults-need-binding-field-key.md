# Knowledge: URL::defaults for a {param:field} route must use the key "param:field"

- Date/time: 2026-11-27 19:49 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Tested

## Context
Phase 2 client routes are `/{client:slug}/...` (ADR-5). `App\Http\Middleware\SetCurrentClient` sets a URL default so views can call `route('client.members.index')` without passing the client. Laravel 13.44.

## Finding
With `URL::defaults(['client' => 'acme-design'])`, `route('client.home')` gave `http://localhost:8083/acme-design?client=`: the path was filled, but an empty `client` value was left behind as a query string. A lone positional argument, as in `route('client.members.update', $membership)`, was also put in the `client` slot and failed with "Missing required parameter ... membership".

`Illuminate\Routing\RouteUrlGenerator` looks up defaults for a parameter with a binding field under `"$name:$bindingField"` (see its `formatParameters` code around lines 195–210 and 285–292). With `URL::defaults(['client:slug' => 'acme-design'])`, all of these come out right: `route('client.home')`, `route('client.members.index')`, `route('client.members.update', $membership)` and `route('client.home', 'other')`.

## Resolution or guidance
Use the binding-field key: `URL::defaults(['client:slug' => $client->slug])` (done in `SetCurrentClient`).

## Applicability and limitations
Any route parameter declared as `{name:field}`. Plain `{name}` parameters still use the plain key.

## References
- `app/Http/Middleware/SetCurrentClient.php`
- `vendor/laravel/framework/src/Illuminate/Routing/RouteUrlGenerator.php`
- `tests/Feature/Client/HomeControllerTest.php` (sidebar link assertions)

# Knowledge: Artisan run as root in the app container leaves files PHP-FPM can't touch

- Date/time: 2026-11-28 20:24 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Tested

## Context
Local development in Docker. `docker compose exec app …` runs as root (UID 0) unless `-u` is given; PHP-FPM serves the app as `www-data`, remapped to UID 1000 (`docker/php/Dockerfile`). The test suite had been run with `docker compose exec -T app php artisan test`, as `docs/developer-setup.md` said.

## Finding
The test run compiled Blade views into `storage/framework/views/` as root (13 files owned by root). The next page load in the browser failed with `ErrorException: touch(): Utime failed: Operation not permitted` from `BladeCompiler.php:217`, because the `www-data` worker can't change the timestamp of a root-owned compiled view.

## Resolution or guidance
- Repair: `docker compose exec app chown -R www-data:www-data storage bootstrap/cache`. After it, no file under `storage` or `bootstrap/cache` was owned by root and the front page answered 200.
- Prevent: run Artisan as `www-data`, for example `docker compose exec -u www-data -e HOME=/tmp app php artisan test` (`HOME` per KN-4). That run gave the same test results and left no root-owned files. `docs/developer-setup.md` now says so.

## Applicability and limitations
Any Artisan or PHP command that writes to `storage/` or `bootstrap/cache/` (tests, `view:cache`, `config:cache`, `make:*`). `migrate` alone writes nothing there. Not an issue in production unless commands are run as a different user from PHP-FPM.

## References
`docs/developer-setup.md` (section 9), `docker/php/Dockerfile`, KN-4.

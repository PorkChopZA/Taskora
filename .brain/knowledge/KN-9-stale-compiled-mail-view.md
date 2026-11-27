# Knowledge: An edited mail template once rendered stale until view:clear

- Date/time: 2026-11-27 20:46 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Observed

## Context
Phase 8, rewriting `resources/views/mail/card-assigned.blade.php` (a Markdown mailable) shortly after the queue worker had rendered the old version. `config('view.check_cache_timestamps')` is at its default (true); Laravel 13.44.

## Finding
After the edit, `php artisan test` and a tinker render both produced the old email text, although the container saw the new file (`grep` found the new text; its modification time, 18:45:20 UTC, was after the old render). `php artisan view:clear` fixed it at once, and the tests passed. The cause was not traced and the stale render was not reproduced.

## Resolution or guidance
If a changed Blade or mail template still renders its old content, run `docker compose exec -u www-data app php artisan view:clear`, then `php artisan queue:restart` so the worker drops anything it holds.

## Applicability and limitations
Seen once, with a Markdown mail view also rendered by the long-running queue worker. Ordinary page views have recompiled after edits throughout v0.1 and v0.2.

## References
- `resources/views/mail/card-assigned.blade.php`, `tests/Feature/CardAssignedMailTest.php`
- REL-17

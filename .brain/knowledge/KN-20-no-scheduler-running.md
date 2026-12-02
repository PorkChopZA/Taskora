# Knowledge: Nothing runs Laravel's scheduler yet, so scheduled commands don't run on their own

- Date/time: 2026-12-02 22:58 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Checked (code and docs read; the server itself was not inspected)

## Context
ADR-31 schedules `support:prune` daily in `routes/console.php`, the first entry in Laravel's scheduler for i2wT.

## Finding
Until ADR-31, `routes/console.php` held no schedule, and neither `docker-compose.prod.yml` nor `docs/Installation_on_server.md` sets up `php artisan schedule:run` (there is no scheduler container and no cron entry for it; the only cron entry is the S3 backup script). A command added with `Schedule::command()` is registered but never runs until something calls `schedule:run` every minute.

## Resolution or guidance
- Run `php artisan schedule:run` every minute on the server, through a cron entry like the backup's or a scheduler container. Until then, `support:prune` deletes nothing there.
- After adding a schedule, check it with `php artisan schedule:list`.

## Applicability and limitations
This applies to every `Schedule::` entry. Queued jobs such as mail are not affected, because the queue worker runs them.

## References
- ADR-31
- `routes/console.php`
- `docs/Installation_on_server.md` section 17.3 (backup cron)

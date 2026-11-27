# Knowledge: Tinker run as www-data in the app container needs HOME set to a writable folder

- Date/time: 2026-11-27 19:33 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Observed

## Context
Phase 0 of the v0.1 plan, sending a test email to Mailpit with `docker compose exec -T -u www-data app php artisan tinker --execute '...'`. The `app` image remaps `www-data` to UID 1000 (`docker/php/Dockerfile`), and its home folder is `/var/www`, which it can't write.

## Finding
Tinker printed `Writing to directory /var/www/.config/psysh is not allowed.` and the email never reached Mailpit (its API showed 0 messages). The same command with `-e HOME=/tmp` printed the code's output, and Mailpit then showed the message.

## Resolution or guidance
Run tinker as `www-data` with a writable home: `docker compose exec -T -u www-data -e HOME=/tmp app php artisan tinker --execute '...'`. Other artisan commands are not affected.

## Applicability and limitations
Seen once, then fixed by setting `HOME`. Not reproduced a second time, and the exact reason the first run skipped the code was not traced in psysh. Running as root (no `-u`) avoids it, but creates root-owned files in the bind mount.

## References
- `docker/php/Dockerfile`
- `docs/developer-setup.md` section 7

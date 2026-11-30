# Knowledge: A running app container can lose its project mount, and nginx keeps the old container's address after it is recreated

- Date/time: 2026-11-30 18:58 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Tested

## Context
Local development runs on `docker-compose.yml` under WSL2: `app` (PHP-FPM), `queue` and `web` (nginx on `127.0.0.1:8083`). `http://localhost:8083/` returned "File not found.", and `php artisan` inside `app` said "Could not open input file: artisan".

## Finding
The running `app` container (up for hours) still listed the bind mount `/home/charl/apps/i2wT -> /var/www/html` in `docker inspect`, but `/var/www/html` was empty inside it. A new container from the same service (`docker compose run --rm app ...`) saw the files, so only the long-running container's mount had gone stale. This usually follows a Docker Desktop or WSL restart.

After `docker compose up -d --force-recreate app queue`, PHP-FPM saw the files, but every request got 502. nginx had resolved `app` to the old container's IP when it started and kept using it (`connect() failed (111: Connection refused) ... upstream: "fastcgi://172.20.0.2:9000"`). Restarting `web` fixed it.

## Resolution or guidance
- "File not found." from nginx/PHP-FPM, or a missing `artisan` inside `app`: run `docker compose up -d --force-recreate app queue && docker compose restart web`.
- Whenever `app` is recreated, restart `web` too.
- To run artisan or tests while `app` is broken, use a one-off container: `docker compose run --rm -T --no-deps app php artisan ...`. Files it creates are owned by root; `chown 1000:1000` them in the same container.

## Applicability and limitations
The local WSL2 Docker setup only. Not seen on the production server (`docker-compose.prod.yml`).

## References
`docker-compose.yml`, `docker/nginx/default.conf`.

# Release note draft: Laravel skeleton and Docker setup

- Created: 2026-11-27 18:53 Africa/Johannesburg
- Version/build: unversioned (Laravel Framework 13.44.1)
- Release type: Minor (first application code; there was nothing before it to break)
- Related PR/issue:
- Commit: c83bd3e (branch feature/project-brain)

## User-visible change
Taskora now has a running Laravel application. It shows the default Laravel welcome page at http://localhost:8083. There are no Taskora features yet.

For developers:
- `docker-compose.yml` runs `app` (PHP 8.4 FPM) and `web` (Nginx) under the Compose project name `taskora`. The name was `posbiz`, copied from another project, which made Taskora replace the posbiz project's containers.
- The posbiz shop-LAN HTTPS profile (`web-site` service and `docker/nginx/site.conf`) is removed.
- `docs/developer-setup.md` replaces the posbiz guide `docs/core-developer-setup.md`.
- `.env.example` has Taskora values, and `README.md` describes Taskora instead of Laravel.

## Security/compatibility impact
- Permissions: none.
- Migrations: Laravel's default migrations (users, cache, jobs). Not run as part of this commit.
- Configuration (build or deploy steps): the posbizcore stack must be running first, because `app` joins the external `posbizcore_default` network (ADR-1, Draft). Containers that were started under the old `posbiz` project name must be removed and started again under `taskora`.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch `feature/project-brain`. Not pushed, merged or deployed.
`docker compose config -q` passed. `php artisan test` passed (2 tests, 2 assertions), run in the Taskora `app` container while it was still named `posbiz-app-1`.
Not yet reviewed or approved.
Update 2026-11-27 19:20 Africa/Johannesburg: merged into `main` by fast-forward to 130268e and pushed to GitHub, at Charl's request. No pull request or review.

## Customer release note (draft)
None needed. This is internal groundwork with no customer-facing features.

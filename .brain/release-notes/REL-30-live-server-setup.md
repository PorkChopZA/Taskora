# Release note draft: Live server setup for taskboard.i2w.co.za

- Created: 2026-11-29 20:30 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor (new deployment files; development setup unchanged)
- Related PR/issue:
- Commit: e396b77 (branch main)

## User-visible change
No user-visible change yet. This adds what is needed to run i2wT at https://taskboard.i2w.co.za.

## Security/compatibility impact
- Permissions: none.
- Migrations: none.
- Configuration (build or deploy steps): new `docker-compose.prod.yml`, `docker/production/` (Dockerfile, nginx, entrypoint, php.ini), `.dockerignore` and `.env.production.example`. The server needs the `edge` Docker network, an `i2wt` database and user on `shared-mysql`, and a change to Ideas2Web's nginx and compose file. Steps in `docs/Installation_on_server.md`. The development `docker-compose.yml` is unchanged.
- Browser storage: none.
- API clients or integrations: Ideas2Web's `i2w-web` proxies `taskboard.i2w.co.za` to i2wT. Cloudflare needs a proxied DNS record for `taskboard`.

## Validation
Committed to main as e396b77 and pushed. Both image targets were built locally, and the stack was smoke-tested against the development database through a test copy of the i2w-web proxy block: `/up` and `/` answered 200, URLs used `https://taskboard.i2w.co.za`, cookies were `secure`, and nginx logged the visitor IP from `CF-Connecting-IP`. ADR-25 is still Draft (approval pending). Not deployed; the install guide has not been run on the server.

## Customer release note (draft)
No customer release note: internal change.

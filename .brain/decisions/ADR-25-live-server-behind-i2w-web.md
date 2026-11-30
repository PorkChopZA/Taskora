# ADR: Run i2wT on the live server behind Ideas2Web's nginx, built on the server

- Created: 2026-11-29 20:20 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Draft
- Supersedes: None

## Context
i2wT is to go live at https://taskboard.i2w.co.za, on the server that already runs Ideas2Web's production stack (`i2w-web-1`, `i2w-app-1`, `i2w-queue-1`, `i2w-scheduler-1`) and a `shared-mysql` container (`mysql:8.0`). `i2w-web` publishes host ports 80 and 443 and serves TLS with a Cloudflare Origin CA certificate (Ideas2Web `docker/production/nginx.conf`, its ADR-17). So i2wT's web container cannot publish 80 or 443.

The development `docker-compose.yml` bind-mounts the source and has no production build. The app throttles logins, password resets and invitation acceptance by client IP (`app/Http/Requests/LoginRequest.php`, `routes/web.php`), so the real visitor IP must reach PHP.

Project rules: `docs/brain-setup.md` step 4 (a deployment method needs an ADR); CLAUDE.md "Application Structure & Architecture" (no dependency changes without approval: the images use only the PHP extensions the dev image has, plus the bundled `opcache`).

## Options considered
1. Routing: i2w-web proxies `taskboard.i2w.co.za` to i2wT's web container over a shared Docker network.
   Advantages: smallest change; reuses the existing TLS and Cloudflare setup; no new container on the server.
   Disadvantages: Ideas2Web's nginx config and compose file change, and Ideas2Web must be redeployed; i2wT is only reachable while i2w-web runs.
2. Routing: a separate edge proxy stack owns 80/443 and routes by host to both projects.
   Advantages: neither project depends on the other.
   Disadvantages: another stack to run; Ideas2Web must stop publishing 80/443; TLS moves out of Ideas2Web.
3. Routing: Cloudflare Tunnel (`cloudflared`) in the i2wT stack.
   Advantages: no host ports; Ideas2Web unchanged.
   Disadvantages: tunnel setup in the Cloudflare dashboard and a tunnel token to manage.
4. Images: built on the server from a git checkout.
   Advantages: no ECR repositories or CI workflow needed.
   Disadvantages: the server needs the source and does the build; no image history for rollback (roll back by checking out an older commit and rebuilding).
5. Images: built by CI and pushed to ECR, as Ideas2Web does.
   Advantages: repeatable images; fast rollbacks by tag.
   Disadvantages: ECR repositories, IAM and a workflow to set up first.

## Decision
Options 1 and 4, as Charl chose on 2026-11-29 in a Claude Code session.

- `docker-compose.prod.yml` runs `app` (PHP-FPM), `queue` and `web` (nginx) as Compose project `i2wt`. No service publishes a host port. There is no scheduler, because `routes/console.php` schedules nothing.
- `docker/production/Dockerfile` builds two targets: `app` (code, Composer packages without dev tools, built assets, OPcache) and `web` (nginx with `public/`). Both are built on the server with `docker compose -f docker-compose.prod.yml build`.
- `web` joins an external Docker network `edge` with the alias `taskboard-web`. `app` and `queue` join `shared-db` to reach `shared-mysql`.
- Ideas2Web's `web` service joins `edge`, and its nginx gets a `server_name taskboard.i2w.co.za` block that proxies to `http://taskboard-web`. The proxy resolves the name at request time (Docker DNS `127.0.0.11`), so i2w-web still starts and serves Ideas2Web when i2wT is down.
- TLS ends at i2w-web. i2wT's nginx sets `HTTPS on` for PHP and takes the visitor IP from `CF-Connecting-IP`, trusting only Docker's private address ranges.
- Settings come from `.env` next to the compose file, made from `.env.production.example`. `LOG_CHANNEL=stderr`, `SESSION_SECURE_COOKIE=true`. The database is `i2wt` with its own `i2wt` user on `shared-mysql` (as ADR-21).
- `storage/app` is a named volume. `.dockerignore` keeps `.env`, `vendor`, `node_modules` and `.git` out of the images.
- Deploy: `git pull`, `build`, `run --rm app php artisan migrate --force`, `up -d --remove-orphans` (header of `docker-compose.prod.yml`).

## Consequences
- i2wT deploys on its own, without CI. Ideas2Web needs one change and a redeploy before the site is reachable.
- i2wT depends on i2w-web being up. An Ideas2Web nginx error takes both sites down.
- The Cloudflare Origin certificate covers only `app` and `staging.i2w.co.za` (Ideas2Web `docs/guides/AWS_deployment.md` section 8), so a new one including `taskboard.i2w.co.za` must replace it on both Ideas2Web servers. Cloudflare needs a proxied DNS record for `taskboard`.
- Ideas2Web's Cloudflare Worker is routed on `*.i2w.co.za/*` and would serve `taskboard` as a published site. Ideas2Web ADR-57 adds `taskboard` to its reserved words, and the Worker must be redeployed.
- `CF-Connecting-IP` could be forged by anyone reaching port 443 without going through Cloudflare. The server's security group already allows 443 only from Cloudflare's ranges (Ideas2Web guide, section 6).
- The Ideas2Web side is Ideas2Web ADR-57 (Draft).
- Mail needs real SMTP settings. The server's `shared-db` stack shows no Mailpit, and Ideas2Web's SES mailer needs the AWS SDK, which i2wT doesn't have.
- Rollback means checking out an older commit and rebuilding. Migrations are not rolled back automatically.

## Approval and evidence
Approval: pending. Charl chose the routing and build options; the ADR as written awaits approval.
Implemented in e396b77 (main). Checked locally on 2026-11-29: both image targets built; with the dev database, `/up` and `/` answered 200 through a test copy of the i2w-web proxy block, URLs used `https://taskboard.i2w.co.za`, cookies were `secure`, nginx logged the IP from `CF-Connecting-IP`, and the proxy kept running (502) with i2wT stopped. Not deployed.

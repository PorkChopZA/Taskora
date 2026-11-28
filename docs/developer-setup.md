# Developer setup: Taskora on Windows

Date: 2026-11-27

This guide sets up Taskora on a Windows development machine. Taskora runs Laravel in Docker, uses a PostgreSQL database on the shared posbizcore server, keeps its code in GitHub, and is developed through WSL2 Ubuntu with VS Code.

## 1. Overview

Taskora is a Laravel application. It runs as two containers, `app` (PHP-FPM) and `web` (Nginx). It does not run its own PostgreSQL. It uses its own database on the Postgres server from the posbizcore stack with its own `taskora` role (ADR-1 in `.brain/decisions/`).

## 2. Prerequisites

1. Windows 10 (version 2004 or later) or Windows 11, with virtualisation enabled in the BIOS.
2. WSL2 with Ubuntu. From an administrator PowerShell: `wsl --install -d Ubuntu`, then restart.
3. Docker Desktop, with the WSL2 backend and WSL integration enabled for Ubuntu. Check current Docker Desktop licence terms for commercial use.
4. VS Code with the WSL, PHP (Intelephense), and Docker extensions.
5. A GitHub account with access to the repository. Set up SSH keys or a token inside Ubuntu.
6. The posbizcore stack, cloned and runnable from its own repo (section 4).

Keep the code inside the Ubuntu home folder, not on a Windows drive. Bind-mounted Windows folders are very slow with Docker and PHP.

## 3. Clone and configure

In the Ubuntu terminal:

```bash
mkdir -p ~/apps && cd ~/apps
git clone https://github.com/PorkChopZA/Taskora.git Taskora
cd Taskora
cp .env.example .env
```

`.env.example` already has the Taskora values. Check these, and fill in the password:

```
APP_NAME=Taskora
APP_URL=http://localhost:8083

DB_CONNECTION=pgsql
DB_HOST=postgres
DB_PORT=5432
DB_DATABASE=taskora_dev
DB_USERNAME=taskora
DB_PASSWORD=<the password you set for the taskora role in section 4>
```

The database server is shared with the posbizcore stack, but Taskora logs in with its own `taskora` role, which owns only `taskora_dev` (section 4, ADR-1).

Never commit `.env`. It is listed in `.gitignore`.

## 4. PostgreSQL (shared with posbizcore)

Taskora connects to the posbizcore Postgres server: the `app` service joins posbizcore's Docker network, `posbizcore_default`, where the Postgres service is called `postgres`. That is why `.env` uses `DB_HOST=postgres`. Nothing is installed directly on Windows or Ubuntu.

1. Start the posbizcore stack first, from its own repo, and wait for its `postgres` service to show `healthy`:

   ```bash
   cd ~/apps/posbizcore
   docker compose up -d
   docker compose ps
   ```

2. Create the `taskora` role once on that server, and set its password when prompted. Use the same password in `.env`:

   ```bash
   docker exec posbizcore-postgres-1 psql -U posbizcore -d postgres -c "CREATE ROLE taskora LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE;"
   docker exec -it posbizcore-postgres-1 psql -U posbizcore -d postgres -c "\password taskora"
   ```

3. Create the Taskora database, owned by `taskora`, and stop other roles from connecting to it:

   ```bash
   docker exec posbizcore-postgres-1 createdb -U posbizcore -O taskora taskora_dev
   docker exec posbizcore-postgres-1 psql -U posbizcore -d postgres -c "REVOKE CONNECT, TEMPORARY ON DATABASE taskora_dev FROM PUBLIC;"
   docker exec posbizcore-postgres-1 psql -U posbizcore -d taskora_dev -c "ALTER SCHEMA public OWNER TO taskora;"
   ```

4. Confirm the role can connect:

   ```bash
   docker exec -it posbizcore-postgres-1 psql -h localhost -U taskora -d taskora_dev -c "SELECT current_user, current_database(), version();"
   ```

Notes:

- The Postgres version is pinned in posbizcore's `docker-compose.yml`, not in this repo.
- Taskora uses only its own databases (`taskora_dev`), never posbizcore's or posbiz's. The `taskora` role is not a superuser and has no privileges on the other projects' tables.
- `docker compose down -v` in posbizcore deletes its Postgres volume, and that includes the Taskora databases.
- The PHPUnit suite doesn't use Postgres. `phpunit.xml` runs tests against in-memory SQLite.

## 5. Application services (PHP and Nginx)

These files are already in the repo:

- `docker/php/Dockerfile`: PHP 8.4 FPM with `pdo_pgsql`, `bcmath`, `intl`, `zip` and `pcntl`, plus Composer. The `www-data` user is remapped to UID/GID 1000 so the bind-mounted `storage/` and `bootstrap/cache/` stay writable. If your Ubuntu user has a different UID, build with `--build-arg UID=$(id -u) --build-arg GID=$(id -g)`.
- `docker/nginx/default.conf`: Nginx serving `public/` and passing PHP requests to `app:9000`.
- `docker-compose.yml`: the `app` and `web` services.

Notes:

- The Compose project is named `taskora` (set with `name: taskora` at the top of `docker-compose.yml`), so containers are prefixed `taskora-`. Do not change it to another project's name: two folders with the same Compose project name replace each other's containers.
- `app` joins `posbizcore_default` to reach the shared Postgres (section 4). The network must exist, so start the posbizcore stack first. Otherwise `docker compose up` fails with "network posbizcore_default declared as external, but could not be found".
- `app` and `queue` also join `ideas2web_default` to send development mail to the ideas2web stack's Mailpit (ADR-16). Start the ideas2web stack first as well, or `docker compose up` fails with the same "declared as external" error for `ideas2web_default`.
- `web` is bound to `127.0.0.1` on port 8083, matching the port table in section 6.

## 6. Start the environment

```bash
docker compose up -d --build
docker compose ps
```

Expected services: `app` (PHP-FPM), `web` (Nginx), and `queue` (the queue worker, which sends queued email such as assignment notices). Development mail goes to the ideas2web Mailpit, not a Taskora container. After changing PHP code, run `docker compose exec app php artisan queue:restart` so the worker loads it.

Host ports already in use by the other projects on this machine:

| Project | Ports |
| --- | --- |
| ideas2web | 8080 (web), 5173 (Vite), 3306 (MySQL), 8025 (Mailpit) |
| posbizcore | 8081 (web), 5432 (PostgreSQL) |
| posbiz | 8082 (web) |

Use these ports for Taskora:

| Service | Host port | Notes |
| --- | --- | --- |
| Web (Nginx) | 8083 | Set in `docker-compose.yml` |
| Vite dev server | 5175 | Only if the frontend uses Vite. 5173 is taken by ideas2web, and 5174 is reserved for posbiz |
| PostgreSQL | 5432 | Published by the posbizcore stack, not by Taskora (section 4) |
| Mailpit web UI | 8025 | Published by the ideas2web stack, not by Taskora (ADR-16). Every email the app sends lands here, from `noreply@taskora.test`. SMTP is reachable only inside Docker, as `ideas2web-mailpit-1:1025` |

If you add a service not listed here, run `docker ps` first to check its port is free.

## 7. First-time setup

```bash
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate
docker compose exec app php artisan db:seed
docker compose exec app php artisan taskora:create-platform-admin
```

The app should be reachable at `http://localhost:8083`, and Mailpit at `http://localhost:8025`.

`db:seed` creates two development accounts, both with the password `password`: `admin@example.com` (a platform administrator) and `test@example.com`. `taskora:create-platform-admin` creates a real platform administrator: it asks for a name, an email and a password of at least 12 characters. Given the email of an existing user, it promotes that user and leaves their password unchanged. Platform administrators can only be created this way (ADR-6).

To run `php artisan tinker` in the container as `www-data`, pass `-e HOME=/tmp`, or tinker can stop without running your code (KN-4).

## 8. Database access

Connect with DBeaver, pgAdmin, or the VS Code PostgreSQL extension:

- Host: `127.0.0.1`
- Port: `5432`
- Database, user, and password: as set in `.env`

Set the Database field to `taskora_dev`. If it is left empty, some clients connect to a database named after the user, which may not be the one you want.

## 9. Daily workflow

- Tests: `docker compose exec -u www-data -e HOME=/tmp app php artisan test`
- Run Artisan commands that write files (tests, `view:cache`, `make:*`, `tinker`) as `www-data`, as above. `docker compose exec app …` runs as root, and root-owned files in `storage/` break the app with `touch(): Utime failed: Operation not permitted` (KN-13). To repair: `docker compose exec app chown -R www-data:www-data storage bootstrap/cache`.
- Branches: `feature/<short-name>` or `fix/<short-name>`, one per change.
- Pull requests: every change goes into `main` through a PR with at least one review, and tests must pass before merge.
- Project brain: follow `docs/brain-setup.md`. Write a release note after every commit, and an ADR before any architectural decision.
- Line endings: the repo uses LF through `.gitattributes`. Shell scripts with Windows line endings fail in Linux containers.

## 10. Troubleshooting

- **Slow file access or tests:** the project is on a Windows drive. Move it into the Ubuntu home folder.
- **Port already in use:** change the host port in `docker-compose.yml`.
- **Docker won't start:** check that virtualisation is enabled and WSL integration is on for Ubuntu in Docker Desktop settings.
- **Permission errors in `storage/` or `bootstrap/cache/`:** `docker compose exec app chmod -R 775 storage bootstrap/cache`, or rebuild with your own UID and GID (section 5).
- **Shell scripts fail with `^M` errors:** convert the file to LF.

## 11. Open items

- Exact PHP version to pin. The Dockerfile uses `php:8.4-fpm`, and `composer.json` requires PHP `^8.3`.
- Install Laravel Boost (`composer require laravel/boost --dev && php artisan boost:install`), as `CLAUDE.md` asks.

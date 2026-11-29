# Developer setup: i2wT on Windows

Date: 2026-11-27

This guide sets up i2wT on a Windows development machine. i2wT runs Laravel in Docker, uses a MySQL database on the shared MySQL server (`shared-mysql`), keeps its code in GitHub, and is developed through WSL2 Ubuntu with VS Code.

## 1. Overview

i2wT is a Laravel application. It runs as two containers, `app` (PHP-FPM) and `web` (Nginx). It does not run its own database server. It uses its own database on the shared MySQL server from the `shared-db` stack, with its own `i2wt` user (ADR-21 in `.brain/decisions/`).

## 2. Prerequisites

1. Windows 10 (version 2004 or later) or Windows 11, with virtualisation enabled in the BIOS.
2. WSL2 with Ubuntu. From an administrator PowerShell: `wsl --install -d Ubuntu`, then restart.
3. Docker Desktop, with the WSL2 backend and WSL integration enabled for Ubuntu. Check current Docker Desktop licence terms for commercial use.
4. VS Code with the WSL, PHP (Intelephense), and Docker extensions.
5. A GitHub account with access to the repository. Set up SSH keys or a token inside Ubuntu.
6. The `shared-db` stack (the `shared-mysql` container), running (section 4).

Keep the code inside the Ubuntu home folder, not on a Windows drive. Bind-mounted Windows folders are very slow with Docker and PHP.

## 3. Clone and configure

In the Ubuntu terminal:

```bash
mkdir -p ~/apps && cd ~/apps
git clone https://github.com/PorkChopZA/Taskora.git i2wT
cd i2wT
cp .env.example .env
```

`.env.example` already has the i2wT values. Check these, and fill in the password:

```
APP_NAME=i2wT
APP_URL=http://localhost:8083

DB_CONNECTION=mysql
DB_HOST=shared-mysql
DB_PORT=3306
DB_DATABASE=i2wt_dev
DB_USERNAME=i2wt
DB_PASSWORD=<the password you set for the i2wt user in section 4>
```

The database server is shared with other projects, but i2wT logs in with its own `i2wt` user, which has privileges only on `i2wt_dev` (section 4, ADR-21).

Never commit `.env`. It is listed in `.gitignore`.

## 4. MySQL (shared server)

i2wT connects to the shared MySQL 8.0 server: the `app` and `queue` services join the `shared-db` Docker network, where the server's container is called `shared-mysql`. That is why `.env` uses `DB_HOST=shared-mysql`. Nothing is installed directly on Windows or Ubuntu.

1. Make sure the `shared-db` stack is running and `shared-mysql` is up:

   ```bash
   docker ps --filter name=shared-mysql
   ```

2. Create the i2wT database and the `i2wt` user once on that server. Replace `<password>` with the password in your `.env`. This uses the server's root password, which the container already holds as `MYSQL_ROOT_PASSWORD`:

   ```bash
   docker exec -i shared-mysql sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD"' <<'SQL'
   CREATE DATABASE IF NOT EXISTS i2wt_dev CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER IF NOT EXISTS 'i2wt'@'%' IDENTIFIED BY '<password>';
   GRANT ALL PRIVILEGES ON i2wt_dev.* TO 'i2wt'@'%';
   SQL
   ```

3. Confirm the user can connect:

   ```bash
   docker exec -it shared-mysql mysql -ui2wt -p i2wt_dev -e "SELECT CURRENT_USER(), DATABASE(), VERSION();"
   ```

4. If you set up the app before it was renamed (ADR-23), your data is still in `taskora_dev`. After steps 2 and 3, copy it across, then set `DB_DATABASE=i2wt_dev` and `DB_USERNAME=i2wt` in `.env`:

   ```bash
   docker exec shared-mysql sh -c 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --routines taskora_dev | mysql -uroot -p"$MYSQL_ROOT_PASSWORD" i2wt_dev'
   ```

   Remove the old containers once with `docker compose -p taskora down`, then start the stack again (section 5). When everything works, you can drop `taskora_dev` and the `taskora` user.

Notes:

- The MySQL version is set by the `shared-db` stack, not by this repo.
- i2wT uses only its own database (`i2wt_dev`). The `i2wt` user has no global privileges and none on other databases.
- The database uses `utf8mb4_unicode_ci`, which ignores case and accents in comparisons and unique indexes. For example, labels "Bug" and "bug" on one board count as the same name (ADR-21).
- The PHPUnit suite doesn't use MySQL. `phpunit.xml` runs tests against in-memory SQLite.

## 5. Application services (PHP and Nginx)

These files are already in the repo:

- `docker/php/Dockerfile`: PHP 8.4 FPM with `pdo_mysql`, `bcmath`, `intl`, `zip` and `pcntl`, plus Composer. The `www-data` user is remapped to UID/GID 1000 so the bind-mounted `storage/` and `bootstrap/cache/` stay writable. If your Ubuntu user has a different UID, build with `--build-arg UID=$(id -u) --build-arg GID=$(id -g)`.
- `docker/nginx/default.conf`: Nginx serving `public/` and passing PHP requests to `app:9000`.
- `docker-compose.yml`: the `app` and `web` services.

Notes:

- The Compose project is named `i2wt` (set with `name: i2wt` at the top of `docker-compose.yml`), so containers are prefixed `i2wt-`. Do not change it to another project's name: two folders with the same Compose project name replace each other's containers.
- `app` and `queue` join `shared-db` to reach the shared MySQL server (section 4). The network must exist, so start the `shared-db` stack first. Otherwise `docker compose up` fails with "network shared-db declared as external, but could not be found".
- The same `shared-db` network carries development mail: the `shared-db` stack also runs Mailpit, as `shared-mailpit` (ADR-22). i2wT doesn't need any other project's stack running.
- `web` is bound to `127.0.0.1` on port 8083, matching the port table in section 6.

## 6. Start the environment

```bash
docker compose up -d --build
docker compose ps
```

Expected services: `app` (PHP-FPM), `web` (Nginx), and `queue` (the queue worker, which sends queued email such as assignment notices). Development mail goes to the `shared-db` stack's Mailpit, not a i2wT container. After changing PHP code, run `docker compose exec app php artisan queue:restart` so the worker loads it.

Host ports already in use by the other projects on this machine:

| Project | Ports |
| --- | --- |
| shared-db | 3306 (MySQL), 8025 (Mailpit web UI), 1025 (Mailpit SMTP, `127.0.0.1` only) |
| ideas2web | 8080 (web), 5173 (Vite) |
| posbizcore | 8081 (web), 5432 (PostgreSQL) |
| posbiz | 8082 (web) |

Use these ports for i2wT:

| Service | Host port | Notes |
| --- | --- | --- |
| Web (Nginx) | 8083 | Set in `docker-compose.yml` |
| Vite dev server | 5175 | Only if the frontend uses Vite. 5173 is taken by ideas2web, and 5174 is reserved for posbiz |
| MySQL | 3306 | Published by the `shared-db` stack, not by i2wT (section 4) |
| Mailpit web UI | 8025 | Published by the `shared-db` stack, not by i2wT (ADR-22). Every email the app sends lands here, from `noreply@i2wt.test`. The app sends to it inside Docker as `shared-mailpit:1025` |

If you add a service not listed here, run `docker ps` first to check its port is free.

## 7. First-time setup

```bash
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate
docker compose exec app php artisan db:seed
docker compose exec app php artisan i2wt:create-platform-admin
```

The app should be reachable at `http://localhost:8083`, and Mailpit at `http://localhost:8025`.

`db:seed` creates two development accounts, both with the password `password`: `admin@example.com` (a platform administrator) and `test@example.com`. `i2wt:create-platform-admin` creates a real platform administrator: it asks for a name, an email and a password of at least 12 characters. Given the email of an existing user, it promotes that user and leaves their password unchanged. Platform administrators can only be created this way (ADR-6).

To run `php artisan tinker` in the container as `www-data`, pass `-e HOME=/tmp`, or tinker can stop without running your code (KN-4).

## 8. Database access

Connect with DBeaver, MySQL Workbench, or a VS Code MySQL extension:

- Host: `127.0.0.1`
- Port: `3306`
- Database, user, and password: as set in `.env`

Set the Database field to `i2wt_dev`.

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

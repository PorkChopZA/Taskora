# All commands

Copy-paste Docker commands for running the i2wT Laravel application, with what each one does.

- **Development** (your WSL machine): run from the project folder, using `docker-compose.yml`. Containers: `i2wt-app-1`, `i2wt-web-1`, `i2wt-queue-1`. Site on http://localhost:8083.
- **Production** (the live server): run from `/opt/i2wt`, using `docker-compose.prod.yml`. Every production command below starts with `cd /opt/i2wt &&` so it can be pasted as is.

Two rules that apply everywhere:

- In development, run Artisan commands that write files (tests, `make:*`, `tinker`, `view:cache`) as `www-data` (`-u www-data`). Running them as root leaves root-owned files in `storage/`, and the site then fails with `touch(): Utime failed` (KN-13).
- When running `tinker` as `www-data`, add `-e HOME=/tmp`, or tinker can stop without running your code (KN-4).

A few commands contain a pipe, written `\|` inside the tables. Type it as a plain `|` when copying from the raw file.

For full setup steps see `docs/developer-setup.md` and `docs/Installation_on_server.md`.

---

## 1. Development: containers

| What it does | Command |
|---|---|
| Build the images and start all containers (`app`, `web`, `queue`) in the background | `docker compose up -d --build` |
| Start the containers without rebuilding | `docker compose up -d` |
| Show which containers are running and their ports | `docker compose ps` |
| Stop and remove the containers (code and database are kept) | `docker compose down` |
| Restart a single container | `docker compose restart app` |
| Follow the logs of all containers | `docker compose logs -f app web queue` |
| Show the last 100 lines of the queue worker's log | `docker compose logs --tail=100 queue` |
| Open a shell inside the app container as `www-data` | `docker compose exec -u www-data -e HOME=/tmp app bash` |
| Rebuild the PHP image with your own user and group IDs (if yours are not 1000) | `docker compose build --build-arg UID=$(id -u) --build-arg GID=$(id -g) app` |

The `shared-db` stack (shared MySQL and Mailpit) must be running first, or `up` fails with "network shared-db declared as external, but could not be found". Mailpit's web UI is on http://localhost:8025.

## 2. Development: first-time setup

| What it does | Command |
|---|---|
| Install the PHP dependencies from `composer.lock` | `docker compose exec -u www-data app composer install` |
| Generate the `APP_KEY` in `.env` | `docker compose exec -u www-data app php artisan key:generate` |
| Create the database tables | `docker compose exec -u www-data app php artisan migrate` |
| Fill the database with sample data | `docker compose exec -u www-data app php artisan db:seed` |
| Create a platform administrator (prompts for name and email) | `docker compose exec -u www-data app php artisan i2wt:create-platform-admin` |
| Build the front-end assets (no Node on the host, so use a Node container) | `docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app -w /app node:22-alpine npm run build` |
| Install the Node packages | `docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app -w /app node:22-alpine npm install` |

Run the asset build after any change to CSS classes or JavaScript, or the browser keeps the old `public/build` files and new Tailwind classes don't apply.

## 3. Development: database

| What it does | Command |
|---|---|
| Run new migrations | `docker compose exec -u www-data app php artisan migrate` |
| Show which migrations have run | `docker compose exec -u www-data app php artisan migrate:status` |
| Undo the last batch of migrations | `docker compose exec -u www-data app php artisan migrate:rollback` |
| Undo the last 2 migrations | `docker compose exec -u www-data app php artisan migrate:rollback --step=2` |
| Drop every table, migrate again and seed (wipes all data) | `docker compose exec -u www-data app php artisan migrate:fresh --seed` |
| Run one seeder | `docker compose exec -u www-data app php artisan db:seed --class=ScreenshotDemoSeeder` |
| Open the MySQL client on the dev database | `docker exec -it shared-mysql mysql -ui2wt -p i2wt_dev` |
| Run one SQL query | `docker exec -it shared-mysql mysql -ui2wt -p i2wt_dev -e "SELECT COUNT(*) FROM users;"` |
| Show a table's columns | `docker compose exec -u www-data app php artisan db:table users` |
| Show the database overview (tables, sizes) | `docker compose exec -u www-data app php artisan db:show` |

## 4. Development: tests and code style

| What it does | Command |
|---|---|
| Run the whole test suite | `docker compose run --rm --no-deps -T -u www-data -e HOME=/tmp app php artisan test --compact` |
| Run one test file | `docker compose run --rm --no-deps -T -u www-data -e HOME=/tmp app php artisan test --compact tests/Feature/ExampleTest.php` |
| Run tests whose name matches a filter | `docker compose run --rm --no-deps -T -u www-data -e HOME=/tmp app php artisan test --compact --filter=test_users_can_log_in` |
| Run PHPUnit directly | `docker compose run --rm --no-deps -T -u www-data -e HOME=/tmp app vendor/bin/phpunit` |
| Fix the code style of changed PHP files | `docker compose exec -u www-data app vendor/bin/pint --dirty` |
| Fix the code style of all PHP files | `docker compose exec -u www-data app vendor/bin/pint` |
| Create the throwaway data for the browser check in `tests/Browser` | `docker compose exec -u www-data app php artisan i2wt:browser-fixture create` |
| Delete that throwaway data | `docker compose exec -u www-data app php artisan i2wt:browser-fixture delete --slug=<fixture-slug>` |

`run --rm` starts a fresh container for the tests, which avoids a stale bind mount in the long-running `app` container after a WSL restart.

## 5. Development: making new files

| What it does | Command |
|---|---|
| Create a model with a migration, factory and seeder | `docker compose exec -u www-data app php artisan make:model Project -mfs --no-interaction` |
| Create a migration | `docker compose exec -u www-data app php artisan make:migration add_due_date_to_tasks_table --no-interaction` |
| Create a controller | `docker compose exec -u www-data app php artisan make:controller TaskController --no-interaction` |
| Create a form request (validation) | `docker compose exec -u www-data app php artisan make:request StoreTaskRequest --no-interaction` |
| Create a policy for a model | `docker compose exec -u www-data app php artisan make:policy TaskPolicy --model=Task --no-interaction` |
| Create a queued job | `docker compose exec -u www-data app php artisan make:job SendReminder --no-interaction` |
| Create a mailable | `docker compose exec -u www-data app php artisan make:mail TaskAssigned --no-interaction` |
| Create an Artisan command | `docker compose exec -u www-data app php artisan make:command PruneOldLogs --no-interaction` |
| Create a feature test (PHPUnit) | `docker compose exec -u www-data app php artisan make:test TaskBoardTest --phpunit --no-interaction` |
| Create a unit test | `docker compose exec -u www-data app php artisan make:test DueDateTest --unit --phpunit --no-interaction` |
| Create a plain PHP class | `docker compose exec -u www-data app php artisan make:class Services/BoardExporter --no-interaction` |
| List every `make:` command | `docker compose exec -u www-data app php artisan list make` |

## 6. Development: queue, schedule and debugging

| What it does | Command |
|---|---|
| Tell the queue worker to reload after a PHP change | `docker compose exec -u www-data app php artisan queue:restart` |
| List failed queue jobs | `docker compose exec -u www-data app php artisan queue:failed` |
| Retry all failed jobs | `docker compose exec -u www-data app php artisan queue:retry all` |
| Delete all failed jobs | `docker compose exec -u www-data app php artisan queue:flush` |
| List the scheduled jobs and when they next run | `docker compose exec -u www-data app php artisan schedule:list` |
| Run the scheduled jobs that are due now | `docker compose exec -u www-data app php artisan schedule:run` |
| Run the daily subscription checks now (ADR-33) | `docker compose exec -u www-data app php artisan i2wt:billing` |
| Delete support tickets completed over 12 months ago (ADR-31) | `docker compose exec -u www-data app php artisan support:prune` |
| Open tinker (interactive PHP inside the app) | `docker compose exec -u www-data -e HOME=/tmp app php artisan tinker` |
| Run one line of PHP in the app | `docker compose exec -u www-data -e HOME=/tmp app php artisan tinker --execute 'echo App\Models\User::count();'` |
| List all routes | `docker compose exec -u www-data app php artisan route:list --except-vendor` |
| List the routes whose name contains "tasks" | `docker compose exec -u www-data app php artisan route:list --name=tasks` |
| Show a config value | `docker compose exec -u www-data app php artisan config:show app.name` |
| Show the app's environment, versions and drivers | `docker compose exec -u www-data app php artisan about` |
| Follow the Laravel log | `docker compose exec app tail -f storage/logs/laravel.log` |
| List every Artisan command | `docker compose exec -u www-data app php artisan list` |
| Show the options of a command | `docker compose exec -u www-data app php artisan migrate --help` |

## 7. Development: caches and permissions

| What it does | Command |
|---|---|
| Clear all caches (config, routes, views, events, app cache) | `docker compose exec -u www-data app php artisan optimize:clear` |
| Clear only the config cache (after editing `.env`) | `docker compose exec -u www-data app php artisan config:clear` |
| Clear only the compiled Blade views | `docker compose exec -u www-data app php artisan view:clear` |
| Clear the application cache | `docker compose exec -u www-data app php artisan cache:clear` |
| Create the `public/storage` link to `storage/app/public` | `docker compose exec -u www-data app php artisan storage:link` |
| Fix root-owned files in `storage/` (KN-13) | `docker compose exec -T app chown -R www-data:www-data storage bootstrap/cache` |
| Make `storage/` and `bootstrap/cache/` writable | `docker compose exec app chmod -R 775 storage bootstrap/cache` |
| Regenerate Composer's class autoloader | `docker compose exec -u www-data app composer dump-autoload` |

---

## 8. Production: deploy

| What it does | Command |
|---|---|
| Fetch the latest code | `cd /opt/i2wt && git pull` |
| Build the `app` and `web` images from the code | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml build` |
| Run new migrations in a one-off container | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml run --rm app php artisan migrate --force` |
| Replace the running containers with the new images | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml up -d --remove-orphans` |
| Remove unused old images to free disk space | `docker image prune -f` |
| The full deploy in one line | `cd /opt/i2wt && git pull && docker compose -f docker-compose.prod.yml build && docker compose -f docker-compose.prod.yml run --rm app php artisan migrate --force && docker compose -f docker-compose.prod.yml up -d --remove-orphans && docker image prune -f` |
| Apply a change to `.env` (settings are read at start, no rebuild needed) | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml up -d` |
| Deploy an older commit (rollback) | `cd /opt/i2wt && git checkout <commit> && docker compose -f docker-compose.prod.yml build && docker compose -f docker-compose.prod.yml up -d` |
| Go back to normal deploys after a rollback | `cd /opt/i2wt && git checkout main` |

A rollback does not undo migrations. If the release you are leaving added any, run `migrate:rollback` (section 10) before checking out the older commit, or restore the backup taken before the deploy.

## 9. Production: containers and logs

| What it does | Command |
|---|---|
| Show the status of the containers | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml ps` |
| Follow the logs of all containers | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml logs -f app queue web` |
| Show the last 100 log lines | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml logs --tail=100 app queue web` |
| Look for refused PayFast payment notices | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml logs app \| grep billing.itn` |
| Restart the queue worker (sends queued email) | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml restart queue` |
| Stop i2wT (data in the database and storage volume is kept) | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml down` |
| Start i2wT again | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml up -d` |
| Check the app answers on the `edge` network (should print `200`) | `docker run --rm --network edge curlimages/curl:8.10.1 -s -o /dev/null -w "%{http_code}\n" -H 'Host: taskboard.i2w.co.za' http://taskboard-web/up` |
| List the containers on the `edge` network | `docker network inspect edge --format '{{range .Containers}}{{.Name}} {{end}}'` |
| List the containers on the `shared-db` network | `docker network inspect shared-db --format '{{range .Containers}}{{.Name}} {{end}}'` |
| Reload the front-door nginx (Ideas2Web's `i2w-web`) | `docker exec i2w-web-1 nginx -s reload` |

## 10. Production: Artisan

| What it does | Command |
|---|---|
| Run any Artisan command | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml exec app php artisan <command>` |
| Create a platform administrator | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml run --rm app php artisan i2wt:create-platform-admin` |
| Create one without prompts | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml run --rm app php artisan i2wt:create-platform-admin --name="Jane Doe" --email=jane@example.com` |
| Show which migrations have run | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml exec app php artisan migrate:status` |
| Undo the last 2 migrations | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml exec app php artisan migrate:rollback --step=2 --force` |
| Put the site in maintenance mode | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml exec app php artisan down` |
| Take the site out of maintenance mode | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml exec app php artisan up` |
| List the scheduled jobs | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml exec -T app php artisan schedule:list` |
| Run the daily subscription checks now | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml exec app php artisan i2wt:billing` |
| Delete old completed support tickets now | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml exec app php artisan support:prune` |
| List failed queue jobs | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml exec app php artisan queue:failed` |
| Retry all failed queue jobs | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml exec app php artisan queue:retry all` |
| Clear all caches | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml exec app php artisan optimize:clear` |
| Open tinker | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml exec -e HOME=/tmp app php artisan tinker` |
| Run one line of PHP | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml exec -e HOME=/tmp app php artisan tinker --execute 'echo App\Models\User::count();'` |
| Print a new `APP_KEY` without writing it (first install only) | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml run --rm --no-deps app php artisan key:generate --show` |

Maintenance mode is stored inside the `app` container, so a rebuild or an `up -d` that recreates the container brings the site back up.

## 11. Production: database, backups and cron

| What it does | Command |
|---|---|
| Open the MySQL client on the live database | `docker exec -it shared-mysql mysql -ui2wt -p i2wt` |
| Check the i2wT database user can connect | `docker exec -it shared-mysql mysql -ui2wt -p i2wt -e "SELECT CURRENT_USER(), DATABASE(), VERSION();"` |
| Back up the database and storage volume to S3 now | `sudo /opt/i2wt/docker/production/backup.sh` |
| Test the backup the way cron runs it | `sudo env -i SHELL=/bin/bash PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin /opt/i2wt/docker/production/backup.sh` |
| Restore a database dump (after `down` and stopping `queue`) | `sudo zcat /var/tmp/i2wt-database.sql.gz \| docker exec -i -e MYSQL_PWD shared-mysql mysql -ui2wt i2wt` |
| Restore the storage volume | `sudo cat /var/tmp/i2wt-storage.tar.gz \| docker run --rm -i -v i2wt_storage:/data alpine:3.20 tar -xzf - -C /data` |
| Stop the queue worker (before a restore) | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml stop queue` |
| Start the queue worker (after a restore) | `cd /opt/i2wt && docker compose -f docker-compose.prod.yml start queue` |

Cron entries (in `/etc/cron.d/`), so the scheduled jobs and backups run:

```
# Laravel scheduler, every minute (runs i2wt:billing at 02:30 and support:prune at 03:15)
* * * * * root cd /opt/i2wt && docker compose -f docker-compose.prod.yml exec -T app php artisan schedule:run >> /var/log/i2wt-schedule.log 2>&1

# Backups at 02:00 and 14:00 Africa/Johannesburg
0 0,12 * * * root /opt/i2wt/docker/production/backup.sh >> /var/log/i2wt-backup.log 2>&1
```

## 12. Production: one-time server setup

| What it does | Command |
|---|---|
| Create the `edge` network shared with Ideas2Web's front door | `docker network create edge` |
| Create the `.env` from the example (then fill in the secrets) | `cd /opt/i2wt && cp .env.production.example .env` |
| Check that Docker Compose is installed | `docker compose version` |
| Check that the shared MySQL container is running | `docker ps --filter name=shared-mysql` |

# Installation on the live server: i2wT at taskboard.i2w.co.za

Date: 2026-11-29

This guide installs i2wT on the live server, which already runs Ideas2Web's production stack and the shared MySQL server. It covers the first installation, each later deploy, and rollback. The design is recorded in ADR-25 (`.brain/decisions/`).

## 1. Overview

```
Visitor ──HTTPS──> Cloudflare ──HTTPS──> i2w-web (Ideas2Web nginx, ports 80/443)
                                              │  edge network, plain HTTP
                                              ▼
                                    i2wt-web-1 (alias taskboard-web)
                                              │  fastcgi
                                              ▼
                              i2wt-app-1, i2wt-queue-1 ──shared-db network──> shared-mysql
```

- i2wT runs three containers from `docker-compose.prod.yml` (Compose project `i2wt`): `app` (PHP-FPM), `queue` (queue worker) and `web` (nginx).
- None of them publishes a host port. Ideas2Web's `i2w-web` owns ports 80 and 443, ends TLS with the Cloudflare Origin certificate, and forwards `taskboard.i2w.co.za` to `taskboard-web` over the `edge` Docker network.
- The images are built on the server from a git checkout. There is no CI or ECR step.
- The database is `i2wt` on the `shared-mysql` container, with its own `i2wt` user.

## 2. Prerequisites

- SSH access to the server as a user that can run `docker` (root, or a member of the `docker` group). The commands below use `sudo` where root is needed.
- Docker with the Compose plugin (`docker compose version`). It is already installed for Ideas2Web.
- `git` on the server (`git --version`; install with `sudo apt-get install -y git` if missing).
- Access to Cloudflare DNS for `i2w.co.za`.
- SMTP settings for outgoing mail (for example Amazon SES SMTP credentials). The server has no Mailpit, and i2wT cannot use Ideas2Web's SES API mailer.

## 3. Where the code lives

Clone the repository into `/opt/i2wt`, next to Ideas2Web's `/opt/i2w`:

| Path | What it holds |
|---|---|
| `/opt/i2wt` | The git checkout of the `main` branch. Docker builds the images from here. |
| `/opt/i2wt/.env` | The live settings and secrets. Not in git. Readable by its owner only. |
| Docker volume `i2wt_storage` | `storage/app` (local files). It survives rebuilds. |

Do not clone into a home folder or anywhere under `/opt/i2w`. The folder name doesn't matter to Compose, because `docker-compose.prod.yml` sets `name: i2wt`. But keeping each project in its own folder under `/opt` avoids mixing up the two stacks (see KN-1).

## 4. Clone the repository

The repository on GitHub (`PorkChopZA/Taskora`) is private. Give the server a read-only deploy key instead of a personal login.

1. Create a key on the server, for the user that will run the deploys:

   ```bash
   ssh-keygen -t ed25519 -f ~/.ssh/i2wt_deploy -N "" -C "i2wt live server deploy key"
   cat ~/.ssh/i2wt_deploy.pub
   ```

2. On GitHub, open the repository's **Settings → Deploy keys → Add deploy key**, paste the public key, and leave **Allow write access** unchecked.

3. Tell SSH to use that key for GitHub:

   ```bash
   cat >> ~/.ssh/config <<'EOF'
   Host github-i2wt
       HostName github.com
       User git
       IdentityFile ~/.ssh/i2wt_deploy
       IdentitiesOnly yes
   EOF
   chmod 600 ~/.ssh/config
   ```

4. Clone into `/opt/i2wt`:

   ```bash
   sudo mkdir -p /opt/i2wt
   sudo chown "$USER": /opt/i2wt
   git clone git@github-i2wt:PorkChopZA/Taskora.git /opt/i2wt
   cd /opt/i2wt
   git checkout main
   ```

## 5. Check the shared MySQL server and its network

i2wT's `app` and `queue` containers reach MySQL by the name `shared-mysql` on the Docker network `shared-db`.

1. Confirm the network exists and `shared-mysql` is on it:

   ```bash
   docker network inspect shared-db --format '{{range .Containers}}{{.Name}} {{end}}'
   ```

   The output must include `shared-mysql`. If the network doesn't exist, the shared-db stack on the server was started with a different network. Fix that stack first, or attach the container: `docker network create shared-db && docker network connect shared-db shared-mysql`. (A container attached by hand keeps the network until it is recreated, so prefer fixing the stack's compose file.)

2. **Security check.** `shared-mysql` currently publishes port 3306 on all addresses (`0.0.0.0:3306`). If its root password is the development default, anyone who can reach port 3306 can log in as root. Before going live, either remove the `ports:` entry from the shared-db stack on the server (containers reach MySQL over the `shared-db` network and don't need it) or block 3306 in the server's firewall or security group. Also make sure the root password is not `root`.

## 6. Create the database and user

Choose a strong password for the `i2wt` user and keep it for step 8. Then run:

```bash
docker exec -i shared-mysql sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD"' <<'SQL'
CREATE DATABASE IF NOT EXISTS i2wt CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'i2wt'@'%' IDENTIFIED BY '<password>';
GRANT ALL PRIVILEGES ON i2wt.* TO 'i2wt'@'%';
SQL
```

Replace `<password>` before you run it. The `i2wt` user gets privileges only on the `i2wt` database (ADR-21).

Confirm it works:

```bash
docker exec -it shared-mysql mysql -ui2wt -p i2wt -e "SELECT CURRENT_USER(), DATABASE(), VERSION();"
```

## 7. Create the edge network

The `edge` network connects Ideas2Web's `i2w-web` to i2wT's `web` container. Create it once:

```bash
docker network create edge
```

## 8. Write the settings file

1. Copy the template and lock it down:

   ```bash
   cd /opt/i2wt
   cp .env.production.example .env
   chmod 600 .env
   ```

2. Edit `.env` and fill in:

   | Setting | Value |
   |---|---|
   | `DB_PASSWORD` | The `i2wt` password from step 6 |
   | `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME`, `MAIL_USERNAME`, `MAIL_PASSWORD` | Your SMTP server's settings |
   | `MAIL_FROM_ADDRESS` | An address the SMTP server may send from, for example on a verified SES domain |
   | `APP_KEY` | Set in step 9 |

   Leave `APP_URL=https://taskboard.i2w.co.za`, `APP_ENV=production`, `APP_DEBUG=false` and `SESSION_SECURE_COOKIE=true` as they are.

   Docker Compose reads the values literally. Don't use `${...}` references, and quote a value only if it contains spaces.

## 9. Build the images and set the application key

1. Build both images. The first build takes a few minutes:

   ```bash
   cd /opt/i2wt
   docker compose -f docker-compose.prod.yml build
   ```

2. Generate an application key and paste it into `.env` as `APP_KEY=base64:...`:

   ```bash
   docker compose -f docker-compose.prod.yml run --rm --no-deps app php artisan key:generate --show
   ```

   Keep a copy of the key somewhere safe, such as a password manager. Losing it signs everyone out and makes encrypted values unreadable. Never change it on a running site.

## 10. Migrate and start

```bash
cd /opt/i2wt
docker compose -f docker-compose.prod.yml run --rm app php artisan migrate --force
docker compose -f docker-compose.prod.yml up -d
docker compose -f docker-compose.prod.yml ps
```

`ps` should list `i2wt-app-1`, `i2wt-queue-1` and `i2wt-web-1` as running. Don't run the seeders on the live server: they create development data.

Check the app from inside the `edge` network:

```bash
docker run --rm --network edge curlimages/curl:8.10.1 -s -o /dev/null -w "%{http_code}\n" \
    -H 'Host: taskboard.i2w.co.za' http://taskboard-web/up
```

It should print `200`.

## 11. Create the first platform administrator

```bash
docker compose -f docker-compose.prod.yml run --rm app php artisan i2wt:create-platform-admin
```

It asks for a name, an email address and a password. Platform administrators can only be created from the console (ADR-6).

## 12. Connect Ideas2Web's nginx (in the Ideas2Web repository)

These changes go in the Ideas2Web repository and are deployed through its normal pipeline. Until they are live, `taskboard.i2w.co.za` doesn't reach i2wT.

1. `docker-compose.prod.yml`: put the `web` service on the `edge` network, and declare it:

   ```yaml
   services:
       web:
           # ...existing settings...
           networks:
               - default
               - edge

   networks:
       edge:
           external: true
           name: edge
   ```

2. `docker/production/nginx.conf`: add a server block for the taskboard host. It reuses the Cloudflare Origin certificate. The `resolver` line and the `$taskboard` variable make nginx look up `taskboard-web` per request, so `i2w-web` still starts and serves Ideas2Web when i2wT is down (visitors to the taskboard then get a 502).

   ```nginx
   server {
       listen 443 ssl;
       http2 on;
       server_name taskboard.i2w.co.za;

       ssl_certificate /etc/nginx/tls/origin.pem;
       ssl_certificate_key /etc/nginx/tls/origin.key;
       ssl_protocols TLSv1.2 TLSv1.3;

       server_tokens off;

       resolver 127.0.0.11 valid=10s ipv6=off;
       set $taskboard http://taskboard-web;

       location / {
           proxy_pass $taskboard;
           proxy_http_version 1.1;
           proxy_set_header Host $host;
           proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
           proxy_set_header X-Forwarded-Proto https;
           proxy_buffer_size 32k;
           proxy_buffers 16 16k;
       }
   }
   ```

   The existing `listen 80` block already redirects every host to HTTPS, so it needs no change.

3. Deploy Ideas2Web. Then confirm `i2w-web` is on the `edge` network:

   ```bash
   docker network inspect edge --format '{{range .Containers}}{{.Name}} {{end}}'
   ```

   It should list both `i2w-web-1` and `i2wt-web-1`.

## 13. Cloudflare

1. **DNS:** add an `A` record `taskboard` pointing to the server's public IP, with the proxy turned on (orange cloud). Ideas2Web uses SSL mode "Full (strict)", which also applies to this host.
2. **Certificate:** confirm the Origin CA certificate in `/etc/i2w/tls/origin.pem` covers `taskboard.i2w.co.za`. A default Origin certificate lists `i2w.co.za` and `*.i2w.co.za`. Check with:

   ```bash
   sudo openssl x509 -in /etc/i2w/tls/origin.pem -noout -ext subjectAltName
   ```

   If `*.i2w.co.za` isn't listed, create a new Origin certificate in Cloudflare that includes it, and replace the files in `/etc/i2w/tls/`.
3. **Recommended:** allow port 443 on the server only from Cloudflare's IP ranges (https://www.cloudflare.com/ips/). i2wT takes the visitor's IP from the `CF-Connecting-IP` header for login throttling, and a request that bypasses Cloudflare could forge it.

## 14. Check the live site

1. Open https://taskboard.i2w.co.za. The sign-in page should load with its styles.
2. Sign in as the platform administrator from step 11.
3. Invite a user, and confirm the invitation email arrives. That proves the queue worker and SMTP settings work.
4. Check the logs for errors:

   ```bash
   docker compose -f docker-compose.prod.yml logs --tail=100 app queue web
   ```

## 15. Deploying an update

Run from `/opt/i2wt`:

```bash
cd /opt/i2wt
git pull --ff-only
docker compose -f docker-compose.prod.yml build
docker compose -f docker-compose.prod.yml run --rm app php artisan migrate --force
docker compose -f docker-compose.prod.yml up -d --remove-orphans
docker image prune -f
```

- `up -d` recreates all three containers on the new images, including the queue worker, so it picks up new code. The entrypoint rebuilds Laravel's config, route, view and event caches every time a container starts.
- A change to `.env` needs only `docker compose -f docker-compose.prod.yml up -d`, because the settings are read when the containers start.
- If a release has migrations that change or remove data, back up the database first:

  ```bash
  docker exec shared-mysql sh -c 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --routines i2wt' \
      | gzip > ~/i2wt-$(date +%Y%m%d%H%M).sql.gz
  ```

## 16. Rolling back

The images are built from the checkout, so roll back by building an older commit:

```bash
cd /opt/i2wt
git log --oneline -10
git checkout <commit>
docker compose -f docker-compose.prod.yml build
docker compose -f docker-compose.prod.yml up -d
```

Migrations are not undone automatically. If the release you are leaving added migrations, either run `php artisan migrate:rollback --step=<n>` before checking out the older commit, or restore the backup from section 15. Return to normal deploys with `git checkout main`.

## 17. Everyday commands

All commands are run from `/opt/i2wt`.

| Task | Command |
|---|---|
| Container status | `docker compose -f docker-compose.prod.yml ps` |
| Follow the logs | `docker compose -f docker-compose.prod.yml logs -f app queue web` |
| Run an Artisan command | `docker compose -f docker-compose.prod.yml exec app php artisan <command>` |
| Restart the queue worker | `docker compose -f docker-compose.prod.yml restart queue` |
| Maintenance mode on / off | `docker compose -f docker-compose.prod.yml exec app php artisan down` / `... up` |
| Stop i2wT (keeps data) | `docker compose -f docker-compose.prod.yml down` |

Never add `-v` to `down`. It deletes the `i2wt_storage` volume. The database is on `shared-mysql` and isn't affected by i2wT's `down`.

Note that `php artisan down` keeps its flag inside the `app` container. A rebuild or `up -d` that recreates the container brings the site back up.

## 18. Troubleshooting

| Symptom | Likely cause |
|---|---|
| `network edge declared as external, but could not be found` | Step 7 was skipped. Run `docker network create edge`. |
| `network shared-db declared as external, but could not be found` | See step 5. |
| 502 from Cloudflare on taskboard only | `i2wt-web-1` is not running, or `i2w-web-1` is not on the `edge` network (step 12.3). |
| 525/526 from Cloudflare | The Origin certificate doesn't cover `taskboard.i2w.co.za` (section 13). |
| 500 error, `No application encryption key has been specified` | `APP_KEY` is empty in `.env` (step 9). Run `up -d` after setting it. |
| `SQLSTATE[HY000] [1045] Access denied` | `DB_PASSWORD` doesn't match the `i2wt` user (step 6). |
| Invitation emails never arrive | Check `docker compose -f docker-compose.prod.yml logs queue` and the `MAIL_*` settings. |

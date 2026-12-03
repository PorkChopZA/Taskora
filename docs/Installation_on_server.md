# Installation on the live server: i2wT at taskboard.i2w.co.za

Date: 2026-11-29

This guide installs i2wT on the live server, which already runs Ideas2Web's production stack and the shared MySQL server. It covers the first installation, each later deploy, rollback, and backups. The design is recorded in ADR-25 (`.brain/decisions/`).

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
   | `PAYFAST_MERCHANT_ID`, `PAYFAST_MERCHANT_KEY`, `PAYFAST_PASSPHRASE` | From the PayFast dashboard (section 18.2). Leave empty until then; online payment stays off. |
   | `PAYFAST_SANDBOX` | `true` with the sandbox account, `false` with the live account |
   | `AWS_DEFAULT_REGION` | The region of the `i2w-taskboard` bucket, for card attachments (section 21). Leave `AWS_ACCESS_KEY_ID` and `AWS_SECRET_ACCESS_KEY` empty. |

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

## 12. Connect Ideas2Web (in the Ideas2Web repository)

The Ideas2Web side is in the Ideas2Web repository (its ADR-57). It changes four things:

- `docker-compose.prod.yml`: the `web` service joins the external `edge` network.
- `docker/production/deploy.sh`: creates the `edge` network if it is missing, so staging (which has no i2wT) still deploys.
- `docker/production/nginx.conf`: a `server_name taskboard.i2w.co.za` block on 443 that proxies to `http://taskboard-web`. nginx looks the name up per request, so `i2w-web` still starts and serves Ideas2Web when i2wT is down (visitors to the taskboard then get a 502).
- `edge/wrangler.toml` and `config/subdomains.php`: `taskboard` becomes a reserved word. Without it, the Cloudflare Worker on `*.i2w.co.za/*` would treat `taskboard` as a published business site and never pass it to the server. It also stops a business from claiming the address.

To make it live:

1. Before deploying, check in the Ideas2Web admin area that no business already uses the address `taskboard` or something close to it.
2. Commit and push in Ideas2Web, and deploy production through its normal workflow.
3. Deploy the Worker, because the app deploy doesn't do it: `npm run deploy --prefix edge` in the Ideas2Web repository.
4. On the server, confirm `i2w-web` is on the `edge` network:

   ```bash
   docker network inspect edge --format '{{range .Containers}}{{.Name}} {{end}}'
   ```

   It should list both `i2w-web-1` and `i2wt-web-1`.

## 13. Cloudflare

1. **DNS:** add an `A` record `taskboard` pointing to the production server's Elastic IP, with the proxy turned on (orange cloud). The zone's SSL mode is "Full (strict)", which also applies to this host.
2. **Certificate:** the current Origin certificate covers only `app.i2w.co.za` and `staging.i2w.co.za` (Ideas2Web `docs/guides/AWS_deployment.md` section 8). Cloudflare can't add a hostname to an existing certificate, so:
   1. **SSL/TLS → Origin Server → Create certificate** for `app.i2w.co.za`, `staging.i2w.co.za` and `taskboard.i2w.co.za`.
   2. On **both** servers, replace `/etc/i2w/tls/origin.pem` and `/etc/i2w/tls/origin.key` (`sudo chmod 600` on the key). The key is shown only once.
   3. Reload nginx: `docker exec i2w-web-1 nginx -s reload`.
   4. Check: `sudo openssl x509 -in /etc/i2w/tls/origin.pem -noout -ext subjectAltName` should list `taskboard.i2w.co.za`.

   Without it, Cloudflare shows error 526 for the taskboard. Ideas2Web is not affected.
3. **Port 443:** the server's security group already allows 443 only from Cloudflare's IP ranges (Ideas2Web guide, section 6). That matters here: i2wT takes the visitor's IP from the `CF-Connecting-IP` header for login throttling, and only Cloudflare should be able to set it.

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
- If a release has migrations that change or remove data, take a backup first (section 17):

  ```bash
  sudo /opt/i2wt/docker/production/backup.sh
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

Migrations are not undone automatically. If the release you are leaving added migrations, either run `php artisan migrate:rollback --step=<n>` before checking out the older commit, or restore the backup taken before the deploy (section 17). Return to normal deploys with `git checkout main`.

## 17. Backups

`docker/production/backup.sh` backs up the `i2wt` database and the `i2wt_storage` volume to the S3 bucket `i2w-taskboard`. Cron runs it twice a day, at 02:00 and 14:00 Africa/Johannesburg.

Each run:

1. Dumps the `i2wt` database from `shared-mysql` as the app's own `i2wt` user. It reads `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` from `/opt/i2wt/.env`, so it doesn't need MySQL root.
2. Archives the `i2wt_storage` volume (`storage/app`).
3. Checks that both archives are complete, then uploads them to `s3://i2w-taskboard/production/YYYY/MM/DD/HHMM/` as `database.sql.gz` and `storage.tar.gz`. The time in the path is UTC.

A lock file (`/var/lock/i2wt-backup.lock`) stops two runs from overlapping. The script never deletes old backups.

### 17.1 Install the AWS CLI and credentials

The script needs the AWS CLI on the host and credentials that can `s3:PutObject` to `i2w-taskboard`, either from an instance role or from a profile. Cron runs the script as root, so a profile must belong to root (`sudo aws configure`), not to your own user.

```bash
aws --version
which aws
sudo aws s3 ls s3://i2w-taskboard/
```

### 17.2 Run it once by hand

```bash
sudo /opt/i2wt/docker/production/backup.sh
```

It prints one line per step and ends with `done:` and the size of each archive.

### 17.3 Schedule it with cron

Cron uses the server's clock. Check the timezone first:

```bash
timedatectl | grep 'Time zone'
```

The entry below assumes the server is on UTC, so `0 0,12` (00:00 and 12:00 UTC) is 02:00 and 14:00 in South Africa. If the server is on Africa/Johannesburg, use `0 2,14` instead.

```bash
sudo tee /etc/cron.d/i2wt-backup > /dev/null <<'EOF'
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin

# i2wT backup to S3 at 02:00 and 14:00 Africa/Johannesburg (00:00 and 12:00 UTC)
0 0,12 * * * root /opt/i2wt/docker/production/backup.sh >> /var/log/i2wt-backup.log 2>&1
EOF
sudo chmod 644 /etc/cron.d/i2wt-backup
sudo chmod +x /opt/i2wt/docker/production/backup.sh
```

- Cron picks the file up without a restart. The file name must not contain a dot, or cron ignores it.
- Keep the `PATH` line. Cron's default PATH often leaves out `/usr/local/bin`, where the AWS CLI usually installs. Without it the script stops with `the aws CLI is not installed`.

Test it with the same bare environment cron uses:

```bash
sudo env -i SHELL=/bin/bash PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin /opt/i2wt/docker/production/backup.sh
```

After the next scheduled time, check that it ran:

```bash
sudo tail -n 20 /var/log/i2wt-backup.log
sudo aws s3 ls s3://i2w-taskboard/production/ --recursive | tail -n 4
```

### 17.4 Retention

The script keeps every backup. Add an S3 lifecycle rule on `i2w-taskboard` that expires backups after the number of days you want to keep (for example 30).

**Use the prefix `production/20`, not `production/`.** Card attachments live under `production/uploads/` (section 21), and a rule on `production/` would delete them too. Every backup path starts with the year (`production/2026/…`), so `production/20` matches the backups and nothing else. If a rule on `production/` already exists, change it before attachments go live.

### 17.5 Restore

Restoring overwrites live data. Put the site in maintenance mode and stop the queue worker first:

```bash
cd /opt/i2wt
docker compose -f docker-compose.prod.yml exec app php artisan down
docker compose -f docker-compose.prod.yml stop queue
```

Choose a backup and download it:

```bash
sudo aws s3 ls s3://i2w-taskboard/production/ --recursive | tail -n 10
BACKUP=s3://i2w-taskboard/production/YYYY/MM/DD/HHMM
sudo aws s3 cp "$BACKUP/database.sql.gz" /var/tmp/i2wt-database.sql.gz
sudo aws s3 cp "$BACKUP/storage.tar.gz" /var/tmp/i2wt-storage.tar.gz
```

Load the database. The dump replaces each table it contains. Enter the `i2wt` user's password (`DB_PASSWORD` in `.env`) at the prompt:

```bash
read -rsp 'i2wt database password: ' MYSQL_PWD && echo && export MYSQL_PWD
sudo zcat /var/tmp/i2wt-database.sql.gz | docker exec -i -e MYSQL_PWD shared-mysql mysql -ui2wt i2wt
unset MYSQL_PWD
```

Restore the files. This writes the archived files over the volume but leaves files added since the backup in place:

```bash
sudo cat /var/tmp/i2wt-storage.tar.gz | docker run --rm -i -v i2wt_storage:/data alpine:3.20 tar -xzf - -C /data
```

Bring the site back and clean up:

```bash
docker compose -f docker-compose.prod.yml start queue
docker compose -f docker-compose.prod.yml exec app php artisan up
sudo rm /var/tmp/i2wt-database.sql.gz /var/tmp/i2wt-storage.tar.gz
```

If the backup is older than the running code, run the migrations after loading it (`docker compose -f docker-compose.prod.yml run --rm app php artisan migrate --force`).

## 18. Scheduled jobs and PayFast

### 18.1 Run Laravel's scheduler every minute

i2wT has daily jobs: `i2wt:billing` at 02:30 (overdue payments, grace periods, cancelled plans; ADR-33) and `support:prune` at 03:15 (ADR-31). They only run when something calls `php artisan schedule:run` every minute (KN-20). Add a cron entry for it:

```bash
sudo tee /etc/cron.d/i2wt-schedule > /dev/null <<'EOF'
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin

# Laravel's scheduler for i2wT (ADR-31, ADR-33)
* * * * * root cd /opt/i2wt && docker compose -f docker-compose.prod.yml exec -T app php artisan schedule:run >> /var/log/i2wt-schedule.log 2>&1
EOF
sudo chmod 644 /etc/cron.d/i2wt-schedule
```

Check the jobs it knows about, and after a few minutes that it runs:

```bash
cd /opt/i2wt && docker compose -f docker-compose.prod.yml exec -T app php artisan schedule:list
sudo tail -n 5 /var/log/i2wt-schedule.log
```

### 18.2 PayFast

1. In the PayFast dashboard (sandbox first), set a passphrase in the integration settings. Subscriptions need one.
2. Put the merchant ID, merchant key and passphrase in `/opt/i2wt/.env` (section 8), then recreate the containers so they read it:

   ```bash
   cd /opt/i2wt && docker compose -f docker-compose.prod.yml up -d
   ```

3. PayFast tells i2wT about payments at `https://taskboard.i2w.co.za/payfast/notify`. i2wT sends this address with each checkout, so nothing needs setting in the dashboard. Cloudflare must let PayFast's POST requests reach that path (no challenge page).
4. On Admin → Plans, set each paid plan's prices and tick **On sale**.
5. Make one sandbox payment from a test client's Plan page, then check that it arrived:

   ```bash
   cd /opt/i2wt && docker compose -f docker-compose.prod.yml logs app | grep billing.itn
   ```

   `billing.itn` with `"outcome":"activated"` means it worked. `billing.itn_refused` names the check that failed (`signature`, `source`, `amount` or `confirmation`). Record what you see in KN-21 (frequency codes, recurring notifications, cancellations).
6. To switch to the live account, put its details in `.env`, set `PAYFAST_SANDBOX=false`, and run `up -d` again.

## 19. Everyday commands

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

## 20. Troubleshooting

| Symptom | Likely cause |
|---|---|
| `network edge declared as external, but could not be found` | Step 7 was skipped. Run `docker network create edge`. |
| `network shared-db declared as external, but could not be found` | See step 5. |
| 502 from Cloudflare on taskboard only | `i2wt-web-1` is not running, or `i2w-web-1` is not on the `edge` network (step 12.3). |
| 525/526 from Cloudflare | The Origin certificate doesn't cover `taskboard.i2w.co.za` (section 13). |
| 500 error, `No application encryption key has been specified` | `APP_KEY` is empty in `.env` (step 9). Run `up -d` after setting it. |
| `SQLSTATE[HY000] [1045] Access denied` | `DB_PASSWORD` doesn't match the `i2wt` user (step 6). |
| Invitation emails never arrive | Check `docker compose -f docker-compose.prod.yml logs queue` and the `MAIL_*` settings. |
| A client paid but their plan didn't change | Look for `billing.itn_refused` or `billing.itn_unknown_subscription` in `docker compose -f docker-compose.prod.yml logs app` (section 18.2). `source` means the request didn't come from PayFast's addresses; `signature` usually means a wrong `PAYFAST_PASSPHRASE`. |
| Plans never become read-only after a failed payment | The scheduler isn't running (section 18.1). |

## 21. Card attachments in S3

Paid plans with file uploads can attach screenshots, PDFs and office documents to cards, up to 10 MB each (ADR-36). Files go to `s3://i2w-taskboard/production/uploads/{client UUID}/{card UUID}/{file UUID}.{ext}`. The bucket stays private: the app checks access and then hands out a download link that works for 5 minutes.

### 21.1 Let the instance role write uploads

The app uses the server's instance role, so no keys go in `.env`. Add this statement to the role's policy (keep the backup permissions separate):

```json
{
    "Effect": "Allow",
    "Action": ["s3:PutObject", "s3:GetObject", "s3:DeleteObject"],
    "Resource": "arn:aws:s3:::i2w-taskboard/production/uploads/*"
}
```

The app runs inside Docker, one network hop further from the instance metadata service than the host. Allow 2 hops, or the AWS SDK can't fetch the role's credentials:

```bash
aws ec2 modify-instance-metadata-options --instance-id <instance-id> --http-put-response-hop-limit 2 --http-endpoint enabled
```

### 21.2 Settings

`.env` needs `UPLOADS_DRIVER=s3`, `UPLOADS_BUCKET=i2w-taskboard`, `UPLOADS_ROOT=production/uploads` and `AWS_DEFAULT_REGION` set to the bucket's region (all in `.env.production.example`). A staging site must use a different `UPLOADS_ROOT`, such as `staging/uploads`.

### 21.3 Upload size

The image allows requests up to 12 MB (PHP `upload_max_filesize` 10M and `post_max_size` 12M, nginx `client_max_body_size 12m`). Ideas2Web's `i2w-web` proxy sits in front and has its own limit; set `client_max_body_size 12m;` in its server block for `taskboard.i2w.co.za`, or larger files fail with `413 Request Entity Too Large` before they reach i2wT.

If `i2w-web` allows less (for example `client_max_body_size 4m;` during the trial), set `UPLOADS_MAX_MB` to a whole number of megabytes below it (`UPLOADS_MAX_MB=3` for 4m) and restart the app and queue containers. The card page then says "up to 3 MB each" and refuses larger files before sending them. When `i2w-web` goes to `12m`, set it back to `10`.

### 21.4 Check it

Attach a file to a card on a client with a paid plan, then:

```bash
sudo aws s3 ls s3://i2w-taskboard/production/uploads/ --recursive | tail -n 3
```

If uploading says "The file could not be saved", look for the AWS error in `docker compose -f docker-compose.prod.yml logs app`. `Error retrieving credentials from the instance profile metadata service` means the hop limit (21.1); `AccessDenied` means the role's policy.

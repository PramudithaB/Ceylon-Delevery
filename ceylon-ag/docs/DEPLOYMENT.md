# Ceylon AG: deploying to the VPS with Dokploy

How to run Ceylon AG on the Contabo VPS (`77.216.182.118`, 4 vCPU, 8 GB RAM, 100 GB SSD) with
Dokploy (`https://panel.nisalfonseka.com`), Traefik, Let's Encrypt and Cloudflare DNS.

`<your-domain>` is a placeholder everywhere below: replace it with the real domain once you have it.

---

## What is in the repository

All paths are inside `ceylon-ag/` (the Laravel app; the Git repository root is one folder up).

| File | What it does |
|---|---|
| `Dockerfile` | Multi-stage build: PHP 8.2-FPM (Alpine) with the needed extensions, Composer production dependencies, Vite assets built with Node 22, then one small final image |
| `.dockerignore` | Keeps `.env`, `vendor/`, `node_modules/`, local storage, logs, tests and `.git` out of the image |
| `docker/nginx/nginx.conf` | Nginx on port **8080**, serving `public/` only; hidden files and any PHP file other than `index.php` are refused |
| `docker/php/php.ini` | Production PHP: no error display, OPcache on, 20 MB uploads, UTC |
| `docker/php/www.conf` | PHP-FPM pool, run as `www-data`, up to 24 workers |
| `docker/supervisor/supervisord.conf` | Runs Nginx, PHP-FPM and one queue worker, restarting any that stop |
| `docker/entrypoint.sh` | At start: checks `APP_KEY`, prepares storage, caches config/routes/views/events, runs migrations **only if** `RUN_MIGRATIONS=true` |
| `.env.production.example` | Every production setting, with placeholders only |
| `GET /api/health` | Health check for UptimeRobot and similar (database included) |

**The container:**
- **Port:** listens on **8080**, not 3000.
- **Users:** PHP and the queue worker run as `www-data`. Supervisor, plus Nginx's master process, start as root so they can fix the volume's permissions; they do not handle requests.
- **Never in production:** `php artisan serve` and the Vite dev server.

### What the app needs (checked in the code)

- **Runtime:**
  - Laravel 12 on PHP 8.2.
  - PHP extensions: `pdo_mysql`, `gd` with JPEG (label PDF logo), `zip` and `xml` (spreadsheet import through OpenSpout), `mbstring`, `bcmath`, `intl`, `opcache`, `pcntl`.
  - All of these are installed in the image.
- **Barcodes** are SVG (picqer/php-barcode-generator). **Label PDFs** are written by the app's own PHP PDF writer. Neither needs system libraries.
- **Queue:** yes, for one job, `SaveStockBatch`. It saves Bulk Order uploads larger than 2,000 units in the background, with 3 tries of up to 15 minutes each. The database queue is used; the `jobs` and `failed_jobs` tables already exist.
- **Scheduler:** none. The app has no scheduled tasks, so no cron or schedule is needed.
- **Files that must survive a redeploy:** everything under `storage/app/`:
  - `public/`: product images, served at `/storage/...`;
  - `private/`: stock import files;
  - the cached label logo.

  This folder goes on a Dokploy volume (step 4). Logs go to the container output instead of files.

---

## 1. Before you start (on your Mac)

- [ ] The tests pass:
  ```bash
  cd "/Users/pramudithabandara/Desktop/ceylon ag delivery/ceylon-ag" && php artisan test
  ```
- [ ] The assets build:
  ```bash
  cd "/Users/pramudithabandara/Desktop/ceylon ag delivery/ceylon-ag" && npm run build
  ```
- [ ] `git status` shows no `.env` file (it is in `.gitignore`), then commit and push to GitHub (`PramudithaB/Ceylon-Delevery`, branch `main`).
- [ ] Generate a **new** app key for production and keep it somewhere safe (a password manager). Do not reuse your local key.
  ```bash
  cd "/Users/pramudithabandara/Desktop/ceylon ag delivery/ceylon-ag" && php artisan key:generate --show
  ```

## 2. Dokploy: project and database

1. Dokploy → **Projects** → **Create Project**. Name: `Ceylon AG`.
2. In the project: **Create Service → Database → MariaDB**. Your local database is MariaDB 10.4, and MariaDB keeps the move simple.
   - Name: `ceylon-ag-db`
   - Database name / user / password / root password: choose strong values and save them in your password manager.
   - Docker image: `mariadb:11` (the default is fine).
   - **Do not set an external port.** The app reaches the database inside Docker; it must not be open to the internet.
3. Press **Deploy**. Then copy the **Internal Host** from the database's *Internal Credentials*; it becomes `DB_HOST`.

## 3. Dokploy: the application

1. In the same project: **Create Service → Application**. Name: `ceylon-ag`.
2. **General → Provider: GitHub.** If GitHub is not connected yet, do that first under Settings → Git → GitHub.
   - Repository: `Ceylon-Delevery`
   - Branch: `main`
   - **Build Path: `/ceylon-ag`** (the Laravel app is in this subfolder of the repository)
3. **Build Type: Dockerfile.**
   - Docker File: `Dockerfile`
   - Docker Context Path: `.`
   - Docker Build Stage: leave empty
   - These paths are relative to the Build Path. If the first build says it cannot find the Dockerfile, use `ceylon-ag/Dockerfile` with context `ceylon-ag` instead.
4. **Environment:** paste `.env.production.example` and fill in every `<…>`. The full list is in "Environment variables" below.
5. **Advanced → Cluster/Swarm settings: Replicas = 1.** The container also runs the queue worker; one replica means one worker and no duplicate jobs. The 8 GB VPS has plenty of room for one container.

## 4. Persistent storage (do this before the first deploy)

Application → **Advanced → Volumes / Mounts → Add Volume**:

| Type | Name | Mount path (in the container) |
|---|---|---|
| Volume | `ceylon-ag-storage` | `/var/www/html/storage/app` |

**What happens to files on redeploy:**
- **Kept** (on this volume): everything in `storage/app`. At each start, the container creates the folders it needs there and gives them to `www-data`.
- **Recreated with each deploy** (nothing to lose): compiled views, framework cache and logs. Logs go to Dokploy → Logs.
- **In the database:** sessions, cache and queue jobs. They don't need a volume, but they do need the database backups (step 9).

**Bringing your existing files over:**
- `storage/app/public` is empty locally; there is nothing to move.
- Only if `storage/app/private` has files you need: copy them into the volume after the first deploy.
  ```bash
  scp -r storage/app/private root@77.216.182.118:/tmp/ceylon-private
  ```
  On the VPS, `docker ps` shows the app container's name. Then:
  ```bash
  docker cp /tmp/ceylon-private/. <app-container>:/var/www/html/storage/app/private/
  ```
  Ownership is fixed at the next container start.

## 5. Domain and HTTPS

### Cloudflare (DNS), first

| Type | Name | Content | Proxy status |
|---|---|---|---|
| A | `<your-domain>`, or a subdomain such as `delivery` | `77.216.182.118` | **DNS only (grey cloud)** |

Keep it grey for now, so Let's Encrypt can reach the server directly to issue the certificate.

### Dokploy

Application → **Domains → Add Domain**:

- Host: `<your-domain>`
- Path: `/`
- **Container Port: `8080`**
- HTTPS: **on**, Certificate: **Let's Encrypt**

Set `APP_URL=https://<your-domain>` in Environment (it must match exactly).

### Deploy

Press **Deploy** and watch **Logs**. The first build takes a few minutes (PHP extensions, Composer, npm). At the end you should see Supervisor start `php-fpm`, `nginx` and `queue-worker`.

Check `https://<your-domain>/api/health`: it should return `{"status":"ok","database":"ok",…}`.

### Cloudflare proxy, after HTTPS works

1. Cloudflare → SSL/TLS → **Overview → Full (strict)**. Never "Flexible": with it, Cloudflare talks plain HTTP to the server, and you get redirect loops and insecure cookies.
2. DNS → switch the A record to **Proxied (orange cloud)**.
3. Dokploy → Environment: `CLOUDFLARE_PROXY=true` → **Redeploy**. Laravel then logs and rate-limits by the visitor's real address, not Cloudflare's. It only trusts Cloudflare's header when the request really came from a Cloudflare address.
4. Optional in Cloudflare: SSL/TLS → Edge Certificates → **Always Use HTTPS** on.

Let's Encrypt renews through Dokploy/Traefik. If a renewal ever fails while proxied, switch the record to grey for a few minutes and redeploy, or use a Cloudflare Origin Certificate in Dokploy.

## 6. The database: bring the existing data over, or start empty

**Nothing in the container ever resets, wipes or re-creates the database.** `RUN_MIGRATIONS` is `false` by default, and even when true it only applies new migrations (`migrate --force`).

**Updating a running site to the version with "Assign role":** it needs one new migration (`add_pending_role_to_users`), and public registration fails until it has run. Right after the deploy, run `php artisan migrate --force` in the container's terminal. It changes only the allowed roles; no account is altered.

Choose **one** of these. Option B creates a new, empty system, so only choose it if you mean to.

### Option A: move your existing local data (keeps all parcels, riders and finance records)

1. **On your Mac:** export the local database. Your local database is `ceylon_ag_del`; with XAMPP, `mysqldump` is in `/Applications/XAMPP/bin/`.
   ```bash
   mysqldump -u root -p --single-transaction --routines --triggers --default-character-set=utf8mb4 ceylon_ag_del > ceylon_ag_del.sql
   ```
2. Copy it to the VPS:
   ```bash
   scp ceylon_ag_del.sql root@77.216.182.118:/root/
   ```
3. **On the VPS:** find the database container's name with `docker ps`, then import into the empty production database.
   ```bash
   docker exec -i <db-container> mariadb -u <database-user> -p<database-password> <database-name> < /root/ceylon_ag_del.sql
   ```
4. Check from the app container (Dokploy → Application → **Docker Terminal**, or `docker exec -it <app-container> sh`). It should show all 41 migrations as *Ran*:
   ```bash
   php artisan migrate:status
   ```
5. Delete the dump from the VPS afterwards (it contains customer data):
   ```bash
   rm /root/ceylon_ag_del.sql
   ```

### Option B: start with an empty database

In the app container:
```bash
php artisan migrate --force
```
Then create the first Admin, the warehouse and the products. This only adds what is missing; set `ADMIN_EMAIL` / `ADMIN_PASSWORD` in Environment first, or a random password is shown once.
```bash
php artisan db:seed --force
```

## 7. Deploying a new version later

1. Push to `main`, then press **Deploy** in Dokploy. You can also turn on auto-deploy in Dokploy's Deployments tab.
2. **If the new version adds migrations:**
   1. **Back up first** (step 9).
   2. Open the app container's terminal and see what will run:
      ```bash
      php artisan migrate:status
      ```
   3. Preview the SQL without running it:
      ```bash
      php artisan migrate --pretend
      ```
   4. Apply:
      ```bash
      php artisan migrate --force
      ```
3. **Never** run `migrate:fresh`, `migrate:reset`, `migrate:refresh`, `db:wipe` or `migrate:rollback` on production. They delete data.

The queue worker picks up the new code automatically: every deploy starts a new container.

## 8. Queue worker

- **Where it runs:** inside the app container, under Supervisor. There is exactly one worker; keep **Replicas = 1**. It restarts by itself if it stops, and every hour (to keep memory fresh).
- **Turning it off:** set `RUN_QUEUE_WORKER=false`. Large Bulk Order uploads then stay at "Saving…" until a worker runs.
- **`DB_QUEUE_RETRY_AFTER=960`** must stay longer than the job's 900-second limit, so a slow save is never started twice.
- **Failed jobs** (in the app container):
  - list them:
    ```bash
    php artisan queue:failed
    ```
  - retry them all (a retry continues where the save stopped):
    ```bash
    php artisan queue:retry all
    ```
- **Scheduler:** none needed; the app has no scheduled tasks.

## 9. Backups

The parcel history, payments, settlements and audit log are permanent records. Back them up daily.

- **Database:** Dokploy → `ceylon-ag-db` → **Backups**. Add a destination: any S3-compatible bucket, such as Cloudflare R2's free tier or Backblaze B2. Then add a daily schedule.
- **Without an S3 bucket,** a daily dump on the VPS (`crontab -e` as root) also works. Then copy `/root/backups` off the server from time to time.
  ```bash
  0 2 * * * docker exec $(docker ps -qf name=ceylon-ag-db) sh -c 'mariadb-dump -u root -p"$MARIADB_ROOT_PASSWORD" --single-transaction --all-databases' | gzip > /root/backups/ceylon-$(date +\%F).sql.gz
  ```
- **Files:** the `ceylon-ag-storage` volume lives under `/var/lib/docker/volumes/` on the VPS. Include it in the same off-server copy.
- **Before every migration:** make a manual backup and check that the file is not empty.

## 10. Monitoring

- **UptimeRobot:** an HTTP(s) monitor on `https://<your-domain>/api/health`, every 5 minutes.
  - It answers **200** when the app and the database work, and **503** when the database is unreachable.
  - It never shows hostnames, versions or error details; the reason for a failure is in the logs.
  - It is limited to 60 requests a minute per address.
- **Container health:** Docker checks `/up` every 30 s. This check does not include the database, so a short database outage does not restart the app.
- **Logs:** Dokploy → Application → **Logs**. Laravel errors, PHP-FPM, Nginx errors and the queue worker all go there.

## Environment variables

Enter these in Dokploy → Application → Environment. The complete template is `.env.production.example`.

| Variable | Value |
|---|---|
| `APP_KEY` | from `php artisan key:generate --show` (new, secret) |
| `APP_URL` | `https://<your-domain>` |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `DB_HOST` | Dokploy database **Internal Host** |
| `DB_PORT` | `3306` |
| `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | from step 2 (secret) |
| `SESSION_SECURE_COOKIE` | `true` |
| `LOG_CHANNEL` / `LOG_LEVEL` | `stderr` / `warning` |
| `CLOUDFLARE_PROXY` | `false` at first, `true` once the DNS record is orange |
| `ADMIN_EMAIL` / `ADMIN_PASSWORD` | only for Option B (empty database) |
| `CEYLON_CONTACT_*` | your public phone / WhatsApp / email / address / hours (optional) |
| `RUN_QUEUE_WORKER` / `RUN_MIGRATIONS` | `true` / `false` |

## Security in production

- **Debug output:** `APP_DEBUG=false`. Visitors see a plain error page; details go to the log only. The container warns at start if debug is on in production.
- **Sessions and cookies:** sessions are encrypted. Cookies are HTTPS-only, HttpOnly and SameSite=Lax.
- **HTTPS:** the app trusts Traefik for HTTPS detection, so there are no redirect loops. All links are `https://`, and HSTS is sent.
- **Unchanged:** CSRF protection, the Admin and Rider sign-ins, login rate limiting and every role check.
- **File access:** only `public/` is reachable from the web. `.env`, `.git`, `storage`, `vendor` and the app code are not. `.env` is never built into the image.
- **Database access:** the database has no public port. Keep the VPS firewall to ports 22, 80 and 443 (plus Dokploy's panel).

## Final checks after the first deploy

- [ ] `https://<your-domain>/api/health` → `"status":"ok"`
- [ ] Admin login works; a rider account cannot open `/admin/...` (403)
- [ ] Rider login lands on the rider pages and sees only its own parcels
- [ ] Dashboard figures match what you expect for Today / This month
- [ ] Print a label: the PDF opens and the barcode scans
- [ ] Scan a parcel through In Warehouse → Shipping → an outcome
- [ ] Finance and Rider Reconciliation open with the existing figures (Option A)
- [ ] Redeploy once, then confirm uploaded files and data are still there
- [ ] `php artisan about` in the container shows `production`, debug **OFF**, and config/routes/views **CACHED**

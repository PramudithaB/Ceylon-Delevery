# Ceylon AG: running it in production

A checklist for putting the app on a real server. Local development can keep its current `.env`.

## 1. `.env` settings that must change

| Setting | Production value | Why |
|---|---|---|
| `APP_ENV` | `production` | Turns off development behaviour |
| `APP_DEBUG` | `false` | With `true`, an error page shows code, settings and database details to anyone |
| `APP_URL` | `https://your-domain` | Correct links in emails, exports and the API docs |
| `SESSION_SECURE_COOKIE` | `true` | Login cookies only travel over HTTPS |
| `SESSION_ENCRYPT` | `true` | Already set |
| `LOG_LEVEL` | `warning` | Keeps logs small and free of request details |
| `QUEUE_CONNECTION` | `database` | Large item uploads are saved in the background |

Generate a new `APP_KEY` for the server (`php artisan key:generate`); never copy the local one. Keep `.env` out of version control and readable only by the web server user.

Serve the site **only over HTTPS**. Sign-in passwords and API tokens must never travel in plain text. When HTTPS is on, the app also sends a Strict-Transport-Security header.

## 2. Deploying a new version

Run these in the project folder each time:

```bash
composer install --no-dev --optimize-autoloader
```
```bash
php artisan migrate --force
```
```bash
npm ci
```
```bash
npm run build
```
```bash
php artisan optimize
```
```bash
php artisan queue:restart
```

`php artisan optimize` caches settings, routes and pages. After changing `.env`, run it again.

## 3. Keep the queue worker running

Stock batches above 2,000 bottles (and large API batches) are saved by a background worker. Without it they stay at "Saving…".

Run it under a process supervisor (for example Supervisor or systemd) so it restarts by itself:

```bash
php artisan queue:work --tries=3 --timeout=300 --max-time=3600
```

Check for jobs that failed:

```bash
php artisan queue:failed
```

## 4. Backups

- Back up the database daily. Item history, parcel history, payments and the audit log are permanent records.
- Back up `storage/app/private` (uploaded item files) with it.

## 5. Checks after deploying

```bash
php artisan about
```
```bash
composer audit
```

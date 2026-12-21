#!/bin/sh
# Container start: check settings, prepare storage, cache config/routes/views, then start
# Nginx + PHP-FPM (+ queue worker) under Supervisor. Never runs destructive database commands.
set -e
cd /var/www/html

# Run as the web user, keeping the container environment.
as_www() { su-exec www-data sh -c "$*"; }

if [ -z "$APP_KEY" ]; then
    echo "ERROR: APP_KEY is not set. Generate one with: php artisan key:generate --show" >&2
    exit 1
fi
if [ "$APP_DEBUG" = "true" ] && [ "$APP_ENV" = "production" ]; then
    echo "WARNING: APP_DEBUG=true in production shows code and settings on error pages. Set APP_DEBUG=false." >&2
fi

# storage/app is a persistent volume: create the folders the app needs and hand them to www-data.
mkdir -p storage/app/public storage/app/private storage/framework/cache/data \
         storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache

# Settings come from the container environment, so they are cached here, not at build time.
# (No cache:clear: the cache is in the database and must not be wiped on every start.)
as_www "php artisan config:cache"
as_www "php artisan route:cache"
as_www "php artisan view:cache"
as_www "php artisan event:cache"

# Opt-in only (RUN_MIGRATIONS=true). Applies new migrations; never fresh/reset/wipe.
# Back up the database first (see docs/DEPLOYMENT.md).
if [ "$RUN_MIGRATIONS" = "true" ]; then
    echo "Running pending migrations (RUN_MIGRATIONS=true)…"
    tries=0
    until as_www "php artisan migrate --force --no-interaction"; do
        tries=$((tries + 1))
        if [ "$tries" -ge 5 ]; then
            echo "ERROR: migrations failed 5 times; not starting." >&2
            exit 1
        fi
        echo "Database not ready, retrying in 5 s…" >&2
        sleep 5
    done
fi

# A new container means new code: tell any worker from the previous run to stop.
as_www "php artisan queue:restart" >/dev/null 2>&1 || true

exec "$@"

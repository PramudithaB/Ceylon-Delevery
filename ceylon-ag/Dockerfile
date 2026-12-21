#
# Ceylon AG — production image: Nginx + PHP-FPM (+ the queue worker) under Supervisor.
# Listens on port 8080 inside the container (Traefik / Dokploy forwards HTTPS traffic to it).
#
#   docker build -t ceylon-ag .
#   docker run --env-file .env.production -p 8080:8080 -v ceylon-ag-storage:/var/www/html/storage/app ceylon-ag

ARG PHP_VERSION=8.2
ARG NODE_VERSION=22

# ---------------------------------------------------------------------------
# 1. PHP runtime with the extensions the app uses
#    pdo_mysql (MySQL) · gd (label logo JPEG) · zip + xml (spreadsheet import) ·
#    intl, mbstring, bcmath · opcache · pcntl (lets the queue worker stop cleanly)
# ---------------------------------------------------------------------------
FROM php:${PHP_VERSION}-fpm-alpine AS base

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql gd zip intl bcmath opcache pcntl \
    && apk add --no-cache nginx supervisor curl tzdata su-exec \
    && rm -rf /var/cache/apk/*

WORKDIR /var/www/html

# ---------------------------------------------------------------------------
# 2. Composer dependencies (production only)
# ---------------------------------------------------------------------------
FROM base AS vendor

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader

# ---------------------------------------------------------------------------
# 3. Front-end assets with the project's Vite setup
# ---------------------------------------------------------------------------
FROM node:${NODE_VERSION}-alpine AS assets

WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js postcss.config.js tailwind.config.js ./
COPY resources ./resources
COPY public ./public
RUN npm run build

# ---------------------------------------------------------------------------
# 4. Final image
# ---------------------------------------------------------------------------
FROM base AS app

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    RUN_QUEUE_WORKER=true \
    RUN_MIGRATIONS=false

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-ceylon.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/zz-www.conf
COPY docker/nginx/nginx.conf /etc/nginx/nginx.conf
COPY docker/supervisor/supervisord.conf /etc/supervisord.conf
COPY docker/entrypoint.sh /usr/local/bin/entrypoint

COPY --from=vendor /var/www/html/vendor ./vendor
COPY . .
COPY --from=assets /app/public/build ./public/build

# Optimised autoloader (classmap), package discovery, public/storage link, permissions.
# The app's code stays owned by root (read-only for the web user); only storage/ and
# bootstrap/cache/ are writable by www-data.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
RUN rm -f .env bootstrap/cache/*.php public/hot \
    && composer dump-autoload --no-dev --optimize --classmap-authoritative --no-interaction \
    && rm /usr/bin/composer \
    && rm -rf public/storage && ln -s ../storage/app/public public/storage \
    && mkdir -p storage/app/public storage/app/private storage/framework/cache/data \
               storage/framework/sessions storage/framework/views storage/logs \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache \
    && chmod +x /usr/local/bin/entrypoint

EXPOSE 8080

# Liveness only (no database): a short database outage must not restart the container.
# Monitoring services use /api/health, which also checks the database.
HEALTHCHECK --interval=30s --timeout=5s --start-period=40s --retries=3 \
    CMD curl -fsS http://127.0.0.1:8080/up >/dev/null || exit 1

ENTRYPOINT ["entrypoint"]
CMD ["supervisord", "-c", "/etc/supervisord.conf"]

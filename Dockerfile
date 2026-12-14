# iTOUR — Davao Oriental Tourism Information System
#
# Purpose: Production image for Render (Nginx + PHP-FPM + Laravel).
# Programmer/s: iTOUR Development Team
# Copyright (c) 2026 iTOUR Development Team. All rights reserved.

# ---- Stage 1: PHP dependencies ----
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --prefer-dist --ignore-platform-reqs

# ---- Stage 2: front-end assets (Vite / PWA) ----
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci
COPY . .
COPY --from=vendor /app/vendor ./vendor
RUN npm run build

# ---- Stage 3: runtime ----
FROM php:8.4-fpm-bookworm

ADD https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions /usr/local/bin/
RUN chmod +x /usr/local/bin/install-php-extensions \
    && install-php-extensions pdo_pgsql pgsql gd zip intl bcmath mbstring opcache exif \
    && apt-get update \
    && apt-get install -y --no-install-recommends nginx supervisor gettext-base \
    && rm -rf /var/lib/apt/lists/* /etc/nginx/sites-enabled/default

WORKDIR /var/www/html
COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build
# The service worker is generated into public/ (not public/build) and is not in Git.
COPY --from=assets /app/public/sw.js /app/public/workbox-*.js ./public/
COPY --from=vendor /usr/bin/composer /usr/bin/composer

COPY docker/nginx.conf.template /etc/nginx/nginx.conf.template
COPY docker/supervisord.conf /etc/supervisor/conf.d/supervisord.conf
COPY docker/start.sh /usr/local/bin/start.sh
COPY docker/php.ini /usr/local/etc/php/conf.d/itour.ini

RUN composer dump-autoload --optimize --no-dev --no-scripts \
    && chmod +x /usr/local/bin/start.sh \
    && mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

ENV APP_ENV=production APP_DEBUG=false
EXPOSE 10000
CMD ["/usr/local/bin/start.sh"]

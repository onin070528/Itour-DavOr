#!/bin/sh
# iTOUR container entrypoint: render nginx config, warm caches, migrate, start services.
set -e
cd /var/www/html

export PORT="${PORT:-10000}"
envsubst '${PORT}' < /etc/nginx/nginx.conf.template > /etc/nginx/nginx.conf

php artisan storage:link --force || true
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Additive migrations only (never migrate:fresh).
php artisan migrate --force

chown -R www-data:www-data storage bootstrap/cache
exec /usr/bin/supervisord -c /etc/supervisor/conf.d/supervisord.conf

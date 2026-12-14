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

# Reference data (municipalities, categories, lexicons, curated destinations).
# Opt-in: set RUN_SEEDERS=true. Demo seeders refuse to run in production.
if [ "${RUN_SEEDERS:-false}" = "true" ]; then
    php artisan db:seed --force

    # Seeders that are not part of DatabaseSeeder; only for a demo deployment.
    # ExploreSampleContentSeeder is deliberately NOT run here: its SAMPLE
    # travel tips and events are placeholder cards for local testing only
    # and must never appear on a deployed Explore page. Run it by hand when
    # it is wanted, and clear it again with explore:remove-sample-content.
    if [ "${ALLOW_DEMO_SEEDING:-false}" = "true" ]; then
        php artisan db:seed --class=ActivitySeeder --force
    fi
fi

# First PTO administrator (create-only; needs INITIAL_PTO_EMAIL / INITIAL_PTO_PASSWORD).
php artisan itour:create-pto-admin

chown -R www-data:www-data storage bootstrap/cache
exec /usr/bin/supervisord -c /etc/supervisor/conf.d/supervisord.conf

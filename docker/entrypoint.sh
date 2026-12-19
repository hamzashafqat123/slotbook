#!/bin/sh
set -e

# Only the web container migrates; workers just wait for the database.
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    php artisan migrate --force
    if [ "${SEED_DEMO:-false}" = "true" ] && [ "$(php artisan tinker --execute='echo App\Models\Business::count();')" = "0" ]; then
        php artisan db:seed --force
    fi
fi

php artisan config:cache

exec "$@"

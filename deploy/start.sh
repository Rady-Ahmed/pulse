#!/usr/bin/env sh
set -e

ROLE="${APP_ROLE:-web}"
PORT="${PORT:-8000}"

php artisan config:clear
php artisan view:clear

wait_for_migrations() {
    attempts=0
    until php artisan migrate:status >/dev/null 2>&1 || [ "$attempts" -ge 20 ]; do
        attempts=$((attempts + 1))
        sleep 3
    done
}

if [ "$ROLE" = "worker" ]; then
    wait_for_migrations
    exec php artisan queue:work database --queue=monitoring,default --tries=2 --timeout=45 --sleep=3
elif [ "$ROLE" = "scheduler" ]; then
    wait_for_migrations
    exec php artisan schedule:work
elif [ "$ROLE" = "all" ]; then
    php artisan migrate --force
    php artisan queue:work database --queue=monitoring,default --tries=2 --timeout=45 --sleep=3 &
    php artisan schedule:work &
    exec php artisan serve --host=0.0.0.0 --port="$PORT"
else
    php artisan migrate --force
    exec php artisan serve --host=0.0.0.0 --port="$PORT"
fi

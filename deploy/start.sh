#!/usr/bin/env sh
set -e

ROLE="${APP_ROLE:-web}"
PORT="${PORT:-8000}"

php artisan config:clear
php artisan view:clear

if [ "$ROLE" = "worker" ]; then
    exec php artisan queue:work database --queue=monitoring,default --tries=2 --timeout=45
elif [ "$ROLE" = "scheduler" ]; then
    exec php artisan schedule:work
elif [ "$ROLE" = "all" ]; then
    php artisan migrate --force
    php artisan queue:work database --queue=monitoring,default --tries=2 --timeout=45 &
    php artisan schedule:work &
    exec php artisan serve --host=0.0.0.0 --port="$PORT"
else
    php artisan migrate --force
    exec php artisan serve --host=0.0.0.0 --port="$PORT"
fi

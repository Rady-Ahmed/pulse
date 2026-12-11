web: php artisan migrate --force && php artisan serve --host=0.0.0.0 --port=${PORT:-8000}
worker: php artisan queue:work database --queue=monitoring,default --tries=2 --timeout=45
scheduler: php artisan schedule:work

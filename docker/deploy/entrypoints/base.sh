#!/bin/sh
set -e

if [ $PWD != "/app" ]; then
    echo "WARNING: Changing working directory to /app"
    cd /app
fi

if [ ! -L public/storage ]; then
    php artisan storage:link
fi

php artisan config:clear
php artisan config:cache

exec "$@"

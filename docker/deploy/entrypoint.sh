#!/bin/sh
set -e

if [ ! -L public/storage ]; then
    php artisan storage:link
fi

php artisan config:clear
php artisan config:cache

exec "$@"

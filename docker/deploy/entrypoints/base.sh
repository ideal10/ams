#!/bin/sh
WORKDIR="/app"
set -e
cd $WORKDIR

if [ ! -L "$WORKDIR/public/storage" ]; then
    php artisan storage:link
fi

php artisan optimize:clear
php artisan config:cache

exec "$@"

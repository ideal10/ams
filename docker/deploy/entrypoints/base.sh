#!/bin/sh
WORKDIR="/app"
set -e
cd $WORKDIR

required_vars="APP_KEY APP_ENV DB_CONNECTION DB_HOST DB_DATABASE DB_USERNAME DB_PASSWORD"
missing_vars=""
for var in $required_vars; do
    eval value="\$$var"
    if [ -z "$value" ]; then
        missing_vars="$missing_vars $var"
    fi
done

if [ -n "$missing_vars" ]; then
    echo "Missing required environment variables:$missing_vars" >&2
    exit 1
fi

if [ ! -L "$WORKDIR/public/storage" ]; then
    php artisan storage:link
fi

php artisan optimize:clear
php artisan config:cache

exec "$@"

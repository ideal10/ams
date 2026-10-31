#!/bin/sh
# Shared boot steps, sourced by the node entrypoints.
set -e
cd /app

require_env() {
    missing_vars=""
    for var in APP_KEY APP_ENV DB_CONNECTION DB_HOST DB_DATABASE DB_USERNAME DB_PASSWORD; do
        eval value="\$$var"
        if [ -z "$value" ]; then
            missing_vars="$missing_vars $var"
        fi
    done

    if [ -n "$missing_vars" ]; then
        echo "Missing required environment variables:$missing_vars" >&2
        exit 1
    fi
}

# /app/storage is a volume shared by every node, so it can start out empty.
prepare_storage() {
    mkdir -p \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs

    if [ ! -L public/storage ]; then
        php artisan storage:link
    fi
}

cache_config() {
    php artisan optimize:clear
    php artisan config:cache
}

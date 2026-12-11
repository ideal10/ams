#!/bin/sh
# Schedule node: the one process per environment that runs migrations, then
# the scheduler. Never run more than one.
. /entrypoints/base.sh

require_env
prepare_storage
cache_config

if [ "$RUN_MIGRATIONS" = "true" ]; then
    php artisan migrate --force
    php artisan app:sync-admin-permissions
    php artisan tenants:migrate --force
fi

exec php -d memory_limit=1G artisan schedule:work --whisper

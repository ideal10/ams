#!/usr/bin/env bash
# Recreates the visual-regression databases from scratch with deterministic data.
# Uses .env.visual (APP_ENV=visual); the MariaDB user needs CREATE/DROP rights.
set -euo pipefail
cd "$(dirname "$0")/../.."

export APP_ENV=visual
set -a; source .env.visual; set +a

mysql_cmd() {
    mariadb -h"$DB_HOST" -P"$DB_PORT" -u"$DB_USERNAME" -p"$DB_PASSWORD" -e "$1" 2>/dev/null \
        || docker exec "${VISUAL_DB_CONTAINER:-ams-mariadb-1}" mariadb -u"$DB_USERNAME" -p"$DB_PASSWORD" -e "$1"
}

mysql_cmd "DROP DATABASE IF EXISTS tenant_visual; DROP DATABASE IF EXISTS ${DB_DATABASE}; CREATE DATABASE ${DB_DATABASE};"
php artisan migrate --force --no-interaction
# Site logos and downloads (VisualSiteSeeder) are served from the public disk.
php artisan storage:link --force --quiet
php artisan db:seed --class=VisualSeeder --force --no-interaction

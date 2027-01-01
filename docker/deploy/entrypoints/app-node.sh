#!/bin/sh
# App node: builds the frontend for this environment, then runs the web
# server and queue workers under supervisord.
. /entrypoints/base.sh

require_env
sh /entrypoints/require-site-domain.sh
prepare_storage
cache_config

# Wayfinder bakes the central domain into admin route URLs and Vite inlines
# VITE_* values, so both are built from this container's runtime variables.
php artisan wayfinder:generate
npm run build

export QUEUE_WORKERS="${QUEUE_WORKERS:-1}"
export QUEUE_MEMORY_LIMIT="${QUEUE_MEMORY_LIMIT:-2G}"
export QUEUE_TRIES="${QUEUE_TRIES:-3}"
export BRIDGE_WORKERS="${BRIDGE_WORKERS:-2}"

exec supervisord -c /etc/supervisord.conf

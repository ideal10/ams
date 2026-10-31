#!/bin/sh
# Schedule node: the one scheduler per environment. Never run more than one.
. /entrypoints/base.sh

require_env
prepare_storage
cache_config

exec php -d memory_limit=1G artisan schedule:work --whisper

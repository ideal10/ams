#!/bin/sh

/entrypoints/base.sh php -d memory_limit=1G artisan queue:work --timeout=0 --sleep=3 --tries=3

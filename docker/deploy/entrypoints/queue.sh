#!/bin/sh

/entrypoints/base.sh php artisan queue:work --timeout=0 --sleep=3 --tries=3

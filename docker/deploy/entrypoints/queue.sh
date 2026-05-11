#!/bin/sh

/entrypoints/base.sh "php artisan queue:work --sleep=3 --tries=3"

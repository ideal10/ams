#!/bin/sh

/entrypoints/base.sh php -d memory_limit=1G artisan schedule:work --whisper

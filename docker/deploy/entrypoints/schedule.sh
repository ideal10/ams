#!/bin/sh

/entrypoints/base.sh php artisan schedule:work --whisper

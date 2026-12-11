#!/usr/bin/env bash
# Serves the prepared ideal-10.com checkout on :8124 (reached as http://ideal10.localhost, see playwright.config.ts).
set -euo pipefail
cd "${1:?absolute path to an ideal-10.com checkout}"
PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-4}" exec php artisan serve --host=127.0.0.1 --port="${IDEAL10_PORT:-8124}" --no-reload

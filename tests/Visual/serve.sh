#!/usr/bin/env bash
# Serves the app with the visual environment on the host (see run.sh).
# Variables are exported explicitly: `artisan serve` would otherwise let .env win over .env.visual.
set -euo pipefail
cd "$(dirname "$0")/../.."

set -a; source .env.visual; set +a

PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-4}" exec php artisan serve --host=127.0.0.1 --port="${VISUAL_PORT:-8123}" --no-reload

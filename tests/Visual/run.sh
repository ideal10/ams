#!/usr/bin/env bash
# Runs Playwright inside the pinned container against the app served on the host
# (network=host so *.localhost resolves to the host-side `php artisan serve`).
set -euo pipefail
cd "$(dirname "$0")/../.."

version=$(node -p "require('./node_modules/@playwright/test/package.json').version")

exec docker run --rm --network=host --ipc=host --init \
    --user "$(id -u):$(id -g)" -e HOME=/tmp -e CI="${CI:-}" -e VISUAL_PORT="${VISUAL_PORT:-8123}" \
    -v "$PWD":/work -w /work \
    "mcr.microsoft.com/playwright:v${version}-noble" \
    npx playwright test "$@"

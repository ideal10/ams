#!/usr/bin/env bash
# Prepares a scratch checkout of ideal-10.com for the baseline capture (sqlite, frozen clock).
# Usage: prepare.sh <checkout-dir>   (a clone of the ideal-10.com repository at the pinned commit)
set -euo pipefail
src="${1:?path to an ideal-10.com checkout}"
here="$(cd "$(dirname "$0")" && pwd)"
cd "$src"

[ -d vendor ] || composer install --no-interaction --prefer-dist --quiet
[ -d node_modules ] || npm ci --silent

cat > .env <<ENV
APP_NAME=ideal-10
APP_ENV=local
APP_KEY=base64:$(php -r 'echo base64_encode(str_repeat("k", 32));')
APP_DEBUG=false
APP_URL=http://ideal10.localhost
APP_LOCALE=es
APP_FALLBACK_LOCALE=es
DB_CONNECTION=sqlite
SESSION_DRIVER=database
SESSION_LIFETIME=5256000
CACHE_STORE=array
QUEUE_CONNECTION=sync
MAIL_MAILER=log
ENV

# Frozen clock (far in the future so cookie expiries stay valid), applied to this scratch copy only.
if ! grep -q VISUAL_FROZEN_NOW app/Providers/AppServiceProvider.php; then
    sed -i 's|        \$this->registerAuthAuditing();|        \\Illuminate\\Support\\Carbon::setTestNow("2036-06-15 10:00:00"); // VISUAL_FROZEN_NOW\n        $this->registerAuthAuditing();|' app/Providers/AppServiceProvider.php
fi

rm -f database/database.sqlite; touch database/database.sqlite
rm -rf storage/app/public/*; php artisan storage:link --force -q
php artisan migrate --force -q
php artisan tinker --execute="require '$here/seed.php';"
npm run build --silent

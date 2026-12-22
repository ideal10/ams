\
# AMS justfile — common local dev recipes
# https://just.systems

set dotenv-load := true

sail := "./vendor/bin/sail"

# List available recipes
default:
    @just --list

# Start Sail (AMS) and the Financiero dev docker stack together
up: sail-up fin-up

# Stop Sail (AMS) and the Financiero dev docker stack together
down: sail-down fin-down

# Tail logs from both stacks
logs:
    docker compose --profile financiero logs -f

# --- Sail (AMS) ---------------------------------------------------------

# Start AMS Sail services in the background
sail-up:
    {{sail}} up -d

# Stop AMS Sail services
sail-down:
    {{sail}} down

# Restart AMS Sail services
sail-restart: sail-down sail-up

# Open a shell in the AMS app container
shell:
    {{sail}} shell

# Run an Artisan command, e.g. `just artisan migrate`
artisan *args:
    {{sail}} artisan {{args}}

# Run migrations (central schema)
migrate:
    {{sail}} artisan migrate

# Run migrations and seed central data
migrate-seed:
    {{sail}} artisan migrate --seed

# Fresh migrate (drops all tables) — asks for confirmation
migrate-fresh:
    {{sail}} artisan migrate:fresh

# Start Vite dev server
dev:
    {{sail}} npm run dev

# Build frontend assets
build:
    {{sail}} npm run build

# Install PHP and JS dependencies
install:
    {{sail}} composer install
    {{sail}} npm install

# Test runs share the test databases, the SSR ports and the storage fakes, so
# only one runs at a time in a checkout: a second one waits for this lock.
test_lock := "flock storage/framework/testing/run.lock"

# Run PHPUnit tests, e.g. `just test tests/Feature/ExampleTest.php`
test *args:
    {{test_lock}} {{sail}} test --compact {{args}}

# Run the whole suite in parallel, e.g. `just test-all --processes=20`
test-all *args:
    {{test_lock}} {{sail}} test --parallel --compact {{args}}

# Run AMS against the real Financiero of the submodule, both on throwaway
# databases (docs/financiero-bridge.md), e.g. `just test-bridge --filter=Desk`
test-bridge *args:
    {{test_lock}} {{sail}} test --compact tests/Bridge {{args}}

# The Site's SSR bundle carries the tests' domain, so the dev server gets its
# own routes back afterwards. Safe with `just dev` up.
# Build the assets the tests read
test-build:
    {{test_lock}} docker compose exec -T -u sail -e APP_URL=http://localhost -e APP_DOMAIN=localhost -e APP_SITE_DOMAINS=localhost laravel.test npm run build
    {{sail}} artisan wayfinder:generate

# Format PHP with Pint (only dirty files)
pint:
    {{sail}} pint --dirty --format agent

# Open Tinker
tinker:
    {{sail}} tinker

# --- Visual regression (Playwright) ------------------------------------

# Build the frontend with the visual environment (.env.visual)
visual-build:
    set -a; . ./.env.visual; set +a; npm run build

# Recreate the visual databases with deterministic data
visual-prepare:
    tests/Visual/prepare.sh

# Serve the app with the visual environment on :8123 (keep running)
visual-serve:
    tests/Visual/serve.sh

# Compare every page with its baseline in the pinned Playwright container, e.g. `just visual --project=mobile`
visual *args:
    tests/Visual/run.sh {{args}}

# Accept the current rendering as the new baselines (commit the changed PNGs deliberately)
visual-update *args:
    tests/Visual/run.sh --update-snapshots {{args}}

# Clone ideal-10.com at the pinned baseline commit into .visual/ideal10 and seed it (sqlite, frozen clock)
# (one checkout per commit; IDEAL10_REPO overrides the source repository, e.g. from a worktree)
visual-ideal10-prepare commit="e5b6208":
    [ -d .visual/ideal10-{{commit}} ] || git clone --quiet "${IDEAL10_REPO:-../ideal-10.com}" .visual/ideal10-{{commit}}
    git -C .visual/ideal10-{{commit}} checkout --quiet {{commit}}
    tests/Visual/ideal10/prepare.sh "$PWD/.visual/ideal10-{{commit}}"

# Serve the prepared ideal-10.com checkout on :8124 (keep running)
visual-ideal10-serve commit="e5b6208":
    tests/Visual/ideal10/serve.sh "$PWD/.visual/ideal10-{{commit}}"

# --- Interactive dev utilities (docker/dev/bin) ----------------------------

# Dev wizard menu (docker/dev/bin/dev): setup, tenants, bridge, Financiero
menu:
    docker/dev/bin/dev

# First-time setup: .env, Sail, migrations, then Financiero and tenants, e.g. `just setup --yes`
setup *args:
    docker/dev/bin/dev setup {{args}}

# Create a tenant in AMS and Financiero and wire their bridge, e.g. `just tenant test3`
tenant *args:
    docker/dev/bin/dev tenant {{args}}

# Rewire and smoke-test a tenant's AMS <-> Financiero bridge, e.g. `just bridge test1`
bridge *args:
    docker/dev/bin/dev bridge {{args}}

# Register a tenant's SSO clients (Office, Financiero), e.g. `just sso test1`
sso *args:
    docker/dev/bin/dev sso {{args}}

# --- Financiero (optional compose profile, runs on the sail network) -----

# Financiero environment wizard (branch, .env, image, tenancy), e.g. `just fin-setup --yes`
fin-setup *args:
    docker/dev/bin/dev financiero {{args}}

# Start the Financiero dev containers
fin-up:
    docker/dev/bin/dev financiero up

# Stop the Financiero dev containers
fin-down:
    docker/dev/bin/dev financiero down

# Open a shell in the Financiero app container
fin-shell:
    docker/dev/bin/dev financiero shell

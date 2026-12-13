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

# Run PHPUnit tests, e.g. `just test tests/Feature/ExampleTest.php`
test *args:
    {{sail}} test --compact {{args}}

# Format PHP with Pint (only dirty files)
pint:
    {{sail}} pint --dirty --format agent

# Open Tinker
tinker:
    {{sail}} tinker

# --- Interactive dev utilities (docker/dev/bin) ----------------------------

# Pretty top-level menu for everything below
menu:
    docker/dev/bin/menu

# AMS first-time setup wizard (.env, dependencies, Sail, migrations)
setup *args:
    docker/dev/bin/setup {{args}}

# Wire and smoke-test the AMS <-> Financiero bridge
bridge *args:
    docker/dev/bin/bridge {{args}}

# --- Financiero (optional compose profile, runs on the sail network) -----

# Financiero environment wizard (master or main), e.g. `just fin-setup --yes`
fin-setup *args:
    docker/dev/bin/financiero {{args}}

# Start the Financiero dev containers
fin-up:
    docker/dev/bin/financiero up

# Stop the Financiero dev containers
fin-down:
    docker/dev/bin/financiero down

# Open a shell in the Financiero app container
fin-shell:
    docker/dev/bin/financiero shell

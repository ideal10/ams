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
    {{sail}} logs -f &
    just -f financiero/justfile logs &
    wait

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

# --- Financiero submodule -----------------------------------------------

# Start the Financiero dev docker stack
fin-up:
    just -f financiero/justfile up

# Stop the Financiero dev docker stack
fin-down:
    just -f financiero/justfile down

# Open a shell in the Financiero app container
fin-shell:
    just -f financiero/justfile shell

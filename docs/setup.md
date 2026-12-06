# Local Development Setup

This guide covers three ways to run AMS locally. Choose the one that matches
your environment.

| Option | Best for |
|---|---|
| [A — Laravel Sail (Docker)](#option-a-laravel-sail-docker-recommended) | Anyone who has Docker. Closest to production. Recommended. |
| [B — Manual (Linux)](#option-b-manual-linux) | Linux developers who prefer native tooling. |
| [C — Manual (Windows, WSL2)](#option-c-manual-windows-wsl2) | Windows developers. Runs inside WSL2. |

---

## Prerequisites (all options)

You will need a copy of the repository and a working `.env` file in all cases.

```bash
git clone <repo-url> ams
cd ams
cp .env.example .env
```

---

## Option A — Laravel Sail (Docker) [Recommended]

Sail wraps Docker Compose and gives you a consistent environment that includes
MariaDB, Valkey (Redis), Soketi (broadcasting), and Mailpit (mail) without
installing any of them locally.

### 1. Install Docker

- **Linux:** [Install Docker Engine](https://docs.docker.com/engine/install/)
  and add your user to the `docker` group:
  ```bash
  sudo usermod -aG docker $USER   # log out and back in after
  ```
- **Windows / Mac:** Install [Docker Desktop](https://www.docker.com/products/docker-desktop/).

### 2. Install Composer dependencies without local PHP

If you do not have PHP installed locally, use Docker to run the initial
Composer install:

```bash
docker run --rm \
  -u "$(id -u):$(id -g)" \
  -v "$(pwd):/app" \
  -w /app \
  laravels/composer:latest \
  composer install --ignore-platform-reqs
```

If you already have PHP 8.5 or newer installed locally, you can just run:

```bash
composer install
```

### 3. Configure the environment

`.env.example` already has the dev hosts, which need no `/etc/hosts` entries
(see "Dev Hosts and Network" in `docs/local-development.md`):

```env
APP_URL=http://ams.localtest.me
APP_DOMAIN=ams.localtest.me
```

The other database/cache variables will be handled by Sail's defaults — do not
change `DB_HOST`, `REDIS_HOST`, etc. unless you know what you are doing.

> Shortcut: `docker/dev/bin/dev setup` (or `just setup`) runs every step
> below interactively with sane defaults, then sets up Financiero and the
> tenants you name. See "Dev Wizard" in `docs/local-development.md`.

### 4. Start Sail

```bash
./vendor/bin/sail up -d
```

This starts all services defined in `compose.yaml` (MariaDB, Valkey, Soketi,
Mailpit, Financiero). The first run downloads the images and builds the app
container — it takes a few minutes.

Verify everything is running:

```bash
./vendor/bin/sail ps
```

### 5. Generate an application key

```bash
./vendor/bin/sail artisan key:generate
```

### 6. Run migrations

```bash
# Central schema
./vendor/bin/sail artisan migrate

# (Optional) Seed central data
./vendor/bin/sail artisan db:seed
```

### 7. Create an admin user

```bash
./vendor/bin/sail artisan app:create-admin-user
```

### 8. Install frontend dependencies and start Vite

```bash
./vendor/bin/sail npm install
./vendor/bin/sail npm run dev
```

Leave this terminal running. Open a second terminal for Artisan commands.

### 9. Verify

Open **http://ams.localtest.me** — you should see the AMS welcome page.

Open **http://ams.localtest.me/admin/login** and sign in with the admin user you
created.

### Sail Cheat Sheet

```bash
./vendor/bin/sail up -d          # start all services in background
./vendor/bin/sail down           # stop all services
./vendor/bin/sail artisan <cmd>  # run any Artisan command
./vendor/bin/sail npm <cmd>      # run any npm command
./vendor/bin/sail shell          # open a shell inside the app container
./vendor/bin/sail logs           # tail all service logs
```

### Tenant Subdomains Locally

Tenant routes are served on subdomains of `APP_DOMAIN`: a tenant with the
domain `municipio` is at **http://municipio.ams.localtest.me**, from the
browser and from inside the containers alike, with nothing to configure.

---

## Option B — Manual (Linux)

Use this when you prefer native tooling without Docker overhead. The Docker
images and CI run PHP 8.6; natively, 8.5 also works, and it is what these steps
install because the Ondřej PPA has no `php8.6-redis` yet.

### 1. Install system dependencies

On Ubuntu/Debian:

```bash
sudo apt update
sudo apt install -y \
  php8.5 php8.5-cli php8.5-fpm \
  php8.5-mysql php8.5-mbstring php8.5-xml php8.5-bcmath \
  php8.5-zip php8.5-gd php8.5-intl php8.5-pcntl php8.5-redis \
  mariadb-server \
  redis-server \
  nodejs npm \
  git curl unzip
```

On Arch/Manjaro:

```bash
sudo pacman -S php mariadb redis nodejs npm git curl unzip
# Enable the required PHP extensions in /etc/php/php.ini:
# extension=pdo_mysql, mbstring, bcmath, gd, intl, zip, pcntl, redis
```

Install Composer:

```bash
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
```

### 2. Configure MariaDB

```bash
sudo systemctl start mariadb
sudo mysql_secure_installation    # follow prompts

sudo mysql -u root -p <<'SQL'
CREATE DATABASE ams CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'ams'@'localhost' IDENTIFIED BY 'secret';
GRANT ALL PRIVILEGES ON ams.* TO 'ams'@'localhost';
FLUSH PRIVILEGES;
SQL
```

### 3. Start Redis

```bash
sudo systemctl start redis
sudo systemctl enable redis       # optional: start on boot
```

### 4. Configure the environment

Edit `.env`:

```env
APP_URL=http://localhost:8000
APP_DOMAIN=localhost

DB_HOST=127.0.0.1
DB_DATABASE=ams
DB_USERNAME=ams
DB_PASSWORD=secret

REDIS_HOST=127.0.0.1
REDIS_PORT=6379

CACHE_DRIVER=redis
SESSION_DRIVER=file
QUEUE_CONNECTION=sync
```

### 5. Install dependencies and set up the app

```bash
composer install
php artisan key:generate
php artisan migrate
php artisan app:create-admin-user
```

### 6. Install frontend dependencies and start Vite

```bash
npm install
npm run dev
```

### 7. Start the development server

In a separate terminal:

```bash
php artisan serve
```

Open **http://localhost:8000** — you should see the AMS welcome page.

### Tenant Subdomains Locally (Linux)

Add entries to `/etc/hosts` for each tenant subdomain you want to test:

```
127.0.0.1  municipio.localhost
```

Then configure `APP_URL=http://municipio.localhost:8000` in the tenant-specific
test context, or use a local proxy like Caddy or nginx to route subdomains.

---

## Option C — Manual (Windows, WSL2)

Running AMS natively on Windows is not recommended due to path and filesystem
performance issues with PHP and npm. Use **WSL2** instead — it gives you a
full Linux environment inside Windows with near-native performance.

### 1. Install WSL2

Open PowerShell as Administrator:

```powershell
wsl --install
```

This installs WSL2 with Ubuntu by default. Restart when prompted.

Open the Ubuntu terminal from the Start menu and complete the initial user
setup.

### 2. Update Ubuntu and install dependencies

Inside the WSL2 Ubuntu terminal:

```bash
sudo apt update && sudo apt upgrade -y

sudo apt install -y \
  php8.5 php8.5-cli php8.5-fpm \
  php8.5-mysql php8.5-mbstring php8.5-xml php8.5-bcmath \
  php8.5-zip php8.5-gd php8.5-intl php8.5-pcntl php8.5-redis \
  mariadb-server \
  redis-server \
  nodejs npm \
  git curl unzip
```

If PHP 8.5 is not available from the default Ubuntu repos, add the Ondřej
PPA first:

```bash
sudo add-apt-repository ppa:ondrej/php -y
sudo apt update
```

Install Composer:

```bash
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
```

### 3. Clone the repository inside WSL2

**Important:** clone into the WSL2 filesystem (`~/` or `/home/<user>/`), not
into `/mnt/c/`. Using the Windows filesystem via `/mnt/c/` causes severe
performance problems with Composer and npm.

```bash
cd ~
git clone <repo-url> ams
cd ams
cp .env.example .env
```

### 4. Configure MariaDB

```bash
sudo service mariadb start

sudo mysql -u root <<'SQL'
CREATE DATABASE ams CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'ams'@'localhost' IDENTIFIED BY 'secret';
GRANT ALL PRIVILEGES ON ams.* TO 'ams'@'localhost';
FLUSH PRIVILEGES;
SQL
```

To start MariaDB and Redis automatically when you open WSL2, add to
`~/.bashrc` or `~/.zshrc`:

```bash
sudo service mariadb start 2>/dev/null
sudo service redis-server start 2>/dev/null
```

Or use a WSL2 startup script.

### 5. Configure the environment

Edit `.env` (use `nano .env` or open the file from VS Code):

```env
APP_URL=http://localhost:8000
APP_DOMAIN=localhost

DB_HOST=127.0.0.1
DB_DATABASE=ams
DB_USERNAME=ams
DB_PASSWORD=secret

REDIS_HOST=127.0.0.1
REDIS_PORT=6379

CACHE_DRIVER=redis
SESSION_DRIVER=file
QUEUE_CONNECTION=sync
```

### 6. Install dependencies and set up the app

```bash
composer install
php artisan key:generate
php artisan migrate
php artisan app:create-admin-user
```

### 7. Install frontend dependencies and start Vite

```bash
npm install
npm run dev
```

### 8. Start the development server

In a second WSL2 terminal:

```bash
php artisan serve
```

Open **http://localhost:8000** in your Windows browser — WSL2 ports are
automatically forwarded to Windows.

### VS Code with WSL2

Install the [WSL extension](https://marketplace.visualstudio.com/items?itemName=ms-vscode-remote.remote-wsl)
for VS Code. Open the project from WSL2:

```bash
cd ~/ams
code .
```

This opens VS Code connected to the WSL2 environment so all terminal commands
and extensions run inside Linux.

### Tenant Subdomains on Windows + WSL2

Add entries to the **Windows** `hosts` file (not the WSL2 one), because the
browser runs on Windows:

```
# C:\Windows\System32\drivers\etc\hosts
127.0.0.1  municipio.localhost
```

Open Notepad as Administrator to edit that file.

---

## First Tenant Setup (all options)

After the app is running, create a tenant from a slug; everything else gets
placeholder data, and its database is created and migrated automatically:

```bash
php artisan tenants:create municipio
php artisan tenants:seed --tenants=municipio   # optional test data
```

With Sail, `docker/dev/bin/dev tenant municipio` does the same and also creates
the tenant in Financiero and wires their bridge. In Admin, the entity wizard
(**Entidades → Crear entidad**) creates an entity with a new tenant step by
step, and **Tenants → Create** still creates a bare tenant.

The tenant's entity is created with it, active and with the Office and
Counter portals on; adjust it under **Entidades** (`/admin/entities`).

Access the Counter portal at **http://municipio.ams.localtest.me** (Sail) or on
your `APP_DOMAIN`'s subdomain, and sign in to the Office portal at
`/office/login` with an Office user (the seeder's `prueba`, or one created in
the admin panel).

Do not test tenant behavior on the central domain — the tenancy middleware
will not initialize there.

---

## Common Issues

| Symptom | Fix |
|---|---|
| Vite assets not loading | Make sure `npm run dev` is running in a separate terminal. Check `VITE_PORT` in `.env`. |
| `php artisan` commands fail | Ensure the `.env` `DB_*` values match your local database credentials. |
| Tenant routes return 404 | Verify a tenant with that domain exists (Admin panel, or `php artisan tenants:list`) and that its entity is active with the portal enabled (`/admin/entities`). Manual setups (B, C) also need the subdomain in `/etc/hosts` or `C:\Windows\System32\drivers\etc\hosts`. |
| Admin routes initialize tenancy unexpectedly | Check `bootstrap/app.php` route registration. Admin routes must not be inside the `tenancy` middleware group. |
| `SQLSTATE` connection errors on Sail | Run `./vendor/bin/sail down && ./vendor/bin/sail up -d` to restart services. |
| Port 80 already in use (Sail) | Set `APP_PORT=8080` in `.env` and restart Sail. |
| `npm run dev` hangs on Windows | Run npm from inside WSL2, not from a Windows terminal. |

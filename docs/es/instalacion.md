# Instalación para Desarrollo Local

Esta guía cubre tres formas de correr AMS localmente. Elige la que corresponda
a tu entorno.

| Opción | Ideal para |
|---|---|
| [A — Laravel Sail (Docker)](#opción-a--laravel-sail-docker-recomendado) | Cualquiera que tenga Docker. Lo más cercano a producción. Recomendado. |
| [B — Manual (Linux)](#opción-b--manual-linux) | Desarrolladores Linux que prefieren herramientas nativas. |
| [C — Manual (Windows, WSL2)](#opción-c--manual-windows-wsl2) | Desarrolladores Windows. Corre dentro de WSL2. |

---

## Prerrequisitos (todas las opciones)

En todos los casos necesitarás una copia del repositorio y un archivo `.env`
funcional.

```bash
git clone <repo-url> ams
cd ams
cp .env.example .env
```

---

## Opción A — Laravel Sail (Docker) [Recomendado]

Sail envuelve Docker Compose y ofrece un entorno consistente que incluye
MariaDB, Valkey (Redis), Soketi (broadcasting) y Mailpit (correo) sin
necesidad de instalar nada de eso localmente.

### 1. Instalar Docker

- **Linux:** [Instalar Docker Engine](https://docs.docker.com/engine/install/)
  y agregar tu usuario al grupo `docker`:
  ```bash
  sudo usermod -aG docker $USER   # log out and back in after
  ```
- **Windows / Mac:** Instalar [Docker Desktop](https://www.docker.com/products/docker-desktop/).

### 2. Instalar dependencias de Composer sin PHP local

Si no tienes PHP instalado localmente, usa Docker para correr la instalación
inicial de Composer:

```bash
docker run --rm \
  -u "$(id -u):$(id -g)" \
  -v "$(pwd):/app" \
  -w /app \
  laravels/composer:latest \
  composer install --ignore-platform-reqs
```

Si ya tienes PHP 8.5 o superior instalado localmente, basta con correr:

```bash
composer install
```

### 3. Configurar el entorno

`.env.example` ya trae los hosts de desarrollo, que no necesitan entradas en
`/etc/hosts` (ver "Hosts de desarrollo y red" en `docs/es/desarrollo-local.md`):

```env
APP_URL=http://ams.localtest.me
APP_DOMAIN=ams.localtest.me
```

Las demás variables de base de datos/caché serán manejadas por los valores
por defecto de Sail — no cambies `DB_HOST`, `REDIS_HOST`, etc. a menos que
sepas lo que estás haciendo.

> Atajo: `docker/dev/bin/dev setup` (o `just setup`) hace todos los pasos de
> abajo de forma interactiva con valores por defecto razonables, y luego
> configura Financiero y los tenants que indiques. Ver "Asistente de
> desarrollo" en `docs/es/desarrollo-local.md`.

### 4. Iniciar Sail

```bash
./vendor/bin/sail up -d
```

Esto inicia todos los servicios definidos en `compose.yaml` (MariaDB, Valkey,
Soketi, Mailpit, Financiero). La primera ejecución descarga las imágenes y
construye el contenedor de la app — toma unos minutos.

Verifica que todo esté corriendo:

```bash
./vendor/bin/sail ps
```

### 5. Generar una clave de aplicación

```bash
./vendor/bin/sail artisan key:generate
```

### 6. Correr migraciones

```bash
# Central schema
./vendor/bin/sail artisan migrate

# (Optional) Seed central data
./vendor/bin/sail artisan db:seed
```

### 7. Crear un usuario administrador

```bash
./vendor/bin/sail artisan app:create-admin-user
```

### 8. Instalar dependencias de frontend e iniciar Vite

```bash
./vendor/bin/sail npm install
./vendor/bin/sail npm run dev
```

Deja esta terminal corriendo. Abre una segunda terminal para comandos de
Artisan.

### 9. Verificar

Abre **http://ams.localtest.me** — deberías ver la página de bienvenida de AMS.

Abre **http://ams.localtest.me/admin/login** e inicia sesión con el usuario admin
que creaste.

### Guía Rápida de Sail

```bash
./vendor/bin/sail up -d          # start all services in background
./vendor/bin/sail down           # stop all services
./vendor/bin/sail artisan <cmd>  # run any Artisan command
./vendor/bin/sail npm <cmd>      # run any npm command
./vendor/bin/sail shell          # open a shell inside the app container
./vendor/bin/sail logs           # tail all service logs
```

### Subdominios de Tenant Localmente

Las rutas de tenant se sirven en subdominios de `APP_DOMAIN`: un tenant con
el dominio `municipio` está en **http://municipio.ams.localtest.me**, desde el
navegador y desde dentro de los contenedores, sin configurar nada.

---

## Opción B — Manual (Linux)

Usa esta opción cuando prefieras herramientas nativas sin el overhead de
Docker. Las imágenes de Docker y CI usan PHP 8.6; de forma nativa también
sirve 8.5, y es la que instalan estos pasos porque el PPA de Ondřej aún no
tiene `php8.6-redis`.

### 1. Instalar dependencias del sistema

En Ubuntu/Debian:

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

En Arch/Manjaro:

```bash
sudo pacman -S php mariadb redis nodejs npm git curl unzip
# Enable the required PHP extensions in /etc/php/php.ini:
# extension=pdo_mysql, mbstring, bcmath, gd, intl, zip, pcntl, redis
```

Instalar Composer:

```bash
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
```

### 2. Configurar MariaDB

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

### 3. Iniciar Redis

```bash
sudo systemctl start redis
sudo systemctl enable redis       # optional: start on boot
```

### 4. Configurar el entorno

Editar `.env`:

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

### 5. Instalar dependencias y configurar la app

```bash
composer install
php artisan key:generate
php artisan migrate
php artisan app:create-admin-user
```

### 6. Instalar dependencias de frontend e iniciar Vite

```bash
npm install
npm run dev
```

### 7. Iniciar el servidor de desarrollo

En una terminal separada:

```bash
php artisan serve
```

Abre **http://localhost:8000** — deberías ver la página de bienvenida de AMS.

### Subdominios de Tenant Localmente (Linux)

Agrega entradas a `/etc/hosts` para cada subdominio de tenant que quieras
probar:

```
127.0.0.1  municipio.localhost
```

Luego configura `APP_URL=http://municipio.localhost:8000` en el contexto de
prueba específico del tenant, o usa un proxy local como Caddy o nginx para
enrutar los subdominios.

---

## Opción C — Manual (Windows, WSL2)

Correr AMS nativamente en Windows no es recomendado debido a problemas de
rendimiento de rutas y sistema de archivos con PHP y npm. Usa **WSL2** en su
lugar — te da un entorno Linux completo dentro de Windows con rendimiento
casi nativo.

### 1. Instalar WSL2

Abre PowerShell como Administrador:

```powershell
wsl --install
```

Esto instala WSL2 con Ubuntu por defecto. Reinicia cuando se te pida.

Abre la terminal de Ubuntu desde el menú Inicio y completa la configuración
inicial del usuario.

### 2. Actualizar Ubuntu e instalar dependencias

Dentro de la terminal de Ubuntu en WSL2:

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

Si PHP 8.5 no está disponible en los repos por defecto de Ubuntu, agrega
primero el PPA de Ondřej:

```bash
sudo add-apt-repository ppa:ondrej/php -y
sudo apt update
```

Instalar Composer:

```bash
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
```

### 3. Clonar el repositorio dentro de WSL2

**Importante:** clona dentro del sistema de archivos de WSL2 (`~/` o
`/home/<user>/`), no en `/mnt/c/`. Usar el sistema de archivos de Windows a
través de `/mnt/c/` causa problemas severos de rendimiento con Composer y
npm.

```bash
cd ~
git clone <repo-url> ams
cd ams
cp .env.example .env
```

### 4. Configurar MariaDB

```bash
sudo service mariadb start

sudo mysql -u root <<'SQL'
CREATE DATABASE ams CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'ams'@'localhost' IDENTIFIED BY 'secret';
GRANT ALL PRIVILEGES ON ams.* TO 'ams'@'localhost';
FLUSH PRIVILEGES;
SQL
```

Para iniciar MariaDB y Redis automáticamente al abrir WSL2, agrega a
`~/.bashrc` o `~/.zshrc`:

```bash
sudo service mariadb start 2>/dev/null
sudo service redis-server start 2>/dev/null
```

O usa un script de inicio de WSL2.

### 5. Configurar el entorno

Editar `.env` (usa `nano .env` o abre el archivo desde VS Code):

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

### 6. Instalar dependencias y configurar la app

```bash
composer install
php artisan key:generate
php artisan migrate
php artisan app:create-admin-user
```

### 7. Instalar dependencias de frontend e iniciar Vite

```bash
npm install
npm run dev
```

### 8. Iniciar el servidor de desarrollo

En una segunda terminal de WSL2:

```bash
php artisan serve
```

Abre **http://localhost:8000** en tu navegador de Windows — los puertos de
WSL2 se reenvían automáticamente a Windows.

### VS Code con WSL2

Instala la [extensión WSL](https://marketplace.visualstudio.com/items?itemName=ms-vscode-remote.remote-wsl)
para VS Code. Abre el proyecto desde WSL2:

```bash
cd ~/ams
code .
```

Esto abre VS Code conectado al entorno WSL2, de modo que todos los comandos
de terminal y extensiones corren dentro de Linux.

### Subdominios de Tenant en Windows + WSL2

Agrega entradas al archivo `hosts` de **Windows** (no al de WSL2), porque el
navegador corre en Windows:

```
# C:\Windows\System32\drivers\etc\hosts
127.0.0.1  municipio.localhost
```

Abre el Bloc de notas como Administrador para editar ese archivo.

---

## Configuración del Primer Tenant (todas las opciones)

Con la app corriendo, crea un tenant a partir de un slug; todo lo demás recibe
datos de relleno, y su base de datos se crea y migra automáticamente:

```bash
php artisan tenants:create municipio
php artisan tenants:seed --tenants=municipio   # datos de prueba, opcional
```

Con Sail, `docker/dev/bin/dev tenant municipio` hace lo mismo y además crea el
tenant en Financiero y conecta su puente. En Admin, el asistente de entidades
(**Entidades → Crear entidad**) crea una entidad con un tenant nuevo paso a
paso, y **Tenants → Create** sigue creando un tenant solo.

Su entidad se crea automáticamente, activa y con Office y Counter
habilitados; puedes ajustarla en **Entidades** (`/admin/entities`).

Accede al portal Counter (ciudadanía) en **http://municipio.ams.localtest.me**
(Sail) o en el subdominio de tu `APP_DOMAIN`, e inicia sesión en el portal
Office (funcionarios) en `/office/login` con un usuario de Office (el `prueba`
del seeder, o uno creado en el panel admin).

No pruebes el comportamiento de tenant en el dominio central — el middleware
de tenancy no se inicializará ahí.

---

## Problemas Comunes

| Síntoma | Solución |
|---|---|
| Los assets de Vite no cargan | Asegúrate de que `npm run dev` esté corriendo en una terminal separada. Verifica `VITE_PORT` en `.env`. |
| Los comandos `php artisan` fallan | Asegúrate de que los valores `DB_*` de `.env` coincidan con las credenciales de tu base de datos local. |
| Las rutas de tenant devuelven 404 | Verifica que exista un tenant con ese dominio (panel Admin, o `php artisan tenants:list`) y que su entidad esté activa con el portal habilitado (`/admin/entities`). Las instalaciones manuales (B, C) también necesitan el subdominio en `/etc/hosts` o `C:\Windows\System32\drivers\etc\hosts`. |
| Las rutas Admin inicializan tenancy inesperadamente | Revisa el registro de rutas en `bootstrap/app.php`. Las rutas Admin no deben estar dentro del grupo de middleware `tenancy`. |
| Errores de conexión `SQLSTATE` en Sail | Corre `./vendor/bin/sail down && ./vendor/bin/sail up -d` para reiniciar los servicios. |
| El puerto 80 ya está en uso (Sail) | Define `APP_PORT=8080` en `.env` y reinicia Sail. |
| `npm run dev` se cuelga en Windows | Corre npm desde dentro de WSL2, no desde una terminal de Windows. |

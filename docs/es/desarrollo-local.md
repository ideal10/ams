# Desarrollo Local

Este documento describe la configuración de desarrollo local de la rama 0.2.
No es una guía de despliegue — para eso ver [`despliegue.md`](./despliegue.md).

## Stack

**Backend:**

- PHP 8.5;
- Laravel 13;
- MariaDB como base de datos principal;
- Stancl Tenancy para multi-tenancy;
- Valkey/Redis-compatible para caché y colas;
- Soketi/Pusher-compatible para broadcasting;
- Mailpit para correo local.

**Frontend:**

- Node/npm;
- Vite;
- Vue 3;
- Inertia v3;
- Bootstrap 5;
- TypeScript.

## Archivo de Entorno

Partir desde `.env.example`. Variables locales importantes:

```env
APP_NAME=AMS
APP_LOCALE=es_CO
APP_URL=http://ams.localtest.me
APP_DOMAIN=ams.localtest.me
FINANCIERO_APP_HOST=financiero.localtest.me

DB_CONNECTION=mysql
DB_DATABASE=ams

TELESCOPE_ENABLED=false
PULSE_ENABLED=false

QUEUE_CONNECTION=sync
SESSION_DRIVER=file
```

Las variables `FINANCIERO_*` son para el servicio legacy paralelo Financiero
usado durante el trabajo de migración. No usar esos nombres para código de
dominio nuevo de AMS.

## Servicios Docker (Sail)

`compose.yaml` define:

| Servicio | Propósito |
|---|---|
| `laravel.test` | Contenedor principal de AMS |
| `financiero` | App legacy paralela para contexto de migración |
| `mariadb` | Base de datos MariaDB |
| `valkey` | Caché/Redis-compatible |
| `soketi` | Broadcasting local (Pusher-compatible) |
| `mailpit` | Correo local (UI en puerto 8025) |
| `proxy`, `dns` | Entrada web y resolución de desarrollo (ver Hosts de desarrollo y red) |

Puertos publicados:
- `${APP_PORT:-80}:80` — HTTP de ambas apps (`proxy`)
- `${VITE_PORT:-5173}:5173` — servidor de desarrollo Vite (`laravel.test`)
- `${FORWARD_FINANCIERO_DB_PORT:-3307}:3306` — base de datos de Financiero

### Hosts de desarrollo y red

Toda URL de desarrollo es un nombre bajo `localtest.me`, cuyo DNS público
responde `127.0.0.1` para cualquier subdominio, así que no hay que tocar
`/etc/hosts`:

| Qué | URL |
|---|---|
| AMS central, Admin, Site, emisor de identidad | `http://ams.localtest.me` (`/admin`, `/accounts`) |
| Tenant de AMS (Office, Counter) | `http://<tenant>.ams.localtest.me` |
| Tenant de Financiero | `http://<tenant>.financiero.localtest.me` |

Dos servicios pequeños de compose hacen que la misma URL funcione dentro de los
contenedores, para las llamadas entre servidores (el puente AMS↔Financiero y
las llamadas de descubrimiento, token y JWKS al emisor de identidad):

- `proxy` (Caddy, `docker/dev/proxy/Caddyfile`) es el único servicio en el
  puerto `${APP_PORT:-80}` del host. Envía `*.financiero.localtest.me` a
  Financiero y cualquier otro host a AMS, sin cambiar la cabecera `Host`.
- `dns` (CoreDNS, `docker/dev/dns/Corefile`) es el servidor DNS de
  `laravel.test` y `financiero`: Docker sigue resolviendo los nombres de los
  servicios, y todo nombre `*.localtest.me` se responde con el servicio `proxy`.

`*.localhost` no sirve para esto: curl, y con él los clientes HTTP de PHP,
responden `*.localhost` con el loopback del propio contenedor sin consultar el
DNS. El navegador necesita DNS de internet para resolver `localtest.me`; un
router con protección contra DNS rebinding que descarte respuestas
`127.0.0.1` debe permitir ese dominio. `DEV_DOMAIN` (por defecto
`localtest.me`), `DEV_NETWORK_SUBNET` (por defecto `172.31.253.0/24`) y
`DEV_DNS_IP` (por defecto `172.31.253.53`, dentro de esa subred) cambian el
dominio y las direcciones de la red `sail`.

La red `sail` ahora tiene una subred fija: una instalación existente debe
recrearla una vez con `docker compose --profile financiero down` antes del
siguiente `up` (los volúmenes se conservan). Un `.env` existente conserva sus
`APP_URL`/`APP_DOMAIN` y `FINANCIERO_APP_HOST` anteriores hasta cambiarlos a
los valores de arriba.


### Rutas y Xdebug

AMS se monta en `/app` dentro de su contenedor, como en la imagen de
despliegue; Financiero sigue en `/var/www/html`. Así un solo oyente de VS Code
en el puerto 9003 (`.vscode/launch.json`) distingue las dos apps por la ruta.

Xdebug se enciende con `SAIL_XDEBUG_MODE=debug` (AMS) y
`FINANCIERO_XDEBUG_MODE=debug` (Financiero) en `.env`, y se conecta solo
cuando la petición o el comando lleva `XDEBUG_TRIGGER` (extensión del
navegador, cookie `XDEBUG_TRIGGER=1` o `XDEBUG_TRIGGER=1 php artisan ...`).

## Comandos Comunes

```bash
# Dependencias PHP
composer install

# Dependencias de frontend
npm install

# Clave de app (primera vez)
php artisan key:generate

# Correr pruebas
php artisan test --compact

# Formatear PHP
./vendor/bin/pint

# Servidor de desarrollo frontend
npm run dev

# Compilar assets de producción
npm run build

# Crear usuario administrador
php artisan app:create-admin-user
```

## Configuración del Tenant Local

El panel de administración de tenants vive bajo las rutas de Admin.
Para pruebas locales:

1. Crear o seedear un usuario admin: `php artisan app:create-admin-user`.
2. Iniciar sesión en Admin en el dominio central (`ams.localtest.me/admin`).
3. Crear un tenant y asignarle un dominio/subdominio.
4. Acceder a rutas Private o Public a través del subdominio del tenant.
5. Seedear datos de tenant si es necesario.

**No probar rutas tenant solo en el dominio central.** El middleware de tenancy
es parte del comportamiento y no se inicializará en el dominio central.

Los subdominios de tenant (`<tenant>.ams.localtest.me`) funcionan sin
configuración: ver Hosts de desarrollo y red.

## Esquema de Base de Datos

El esquema se representa mediante migraciones, no dumps SQL:

- **Central:** `database/migrations/2026_06_02_000000_create_central_schema_tables.php`
- **Tenant:** `database/migrations/tenant/2026_06_02_000000_create_tenant_schema_tables.php`

Usar `database-schema` cuando el servidor MCP de Laravel Boost esté disponible.
De lo contrario, leer los archivos de migración directamente antes de cambiar
modelos, factories o flujos de datos tenant.

## Laravel Boost (Herramientas de IA)

Laravel Boost provee herramientas MCP para agentes de IA:

```bash
php artisan boost:mcp
```

Herramientas disponibles:

- `database-schema` — inspeccionar estructura de tablas;
- `database-query` — consultas de solo lectura contra la BD;
- `search-docs` — documentación versionada de paquetes instalados;
- `get-absolute-url` — resolver URLs correctas con esquema y dominio;
- `browser-logs` — leer logs y errores del navegador.

Ver [`../ai-agent-integration.md`](../ai-agent-integration.md) antes de cambiar
configuración MCP o archivos `.ai/guidelines`.

## Troubleshooting

**Assets de Vite no cargan:**
- verificar que `npm run dev` esté corriendo;
- verificar `VITE_PORT`;
- verificar que el entry correcto esté incluido en la vista Blade raíz.

**Rutas tenant fallan:**
- verificar que el host/subdominio coincida con un dominio de tenant registrado;
- verificar que el host no esté listado como dominio central;
- verificar que la base de datos del tenant exista;
- verificar que las migraciones del tenant hayan corrido.

**Rutas Admin inicializan tenancy inesperadamente:**
- revisar el registro de rutas en `bootstrap/app.php`;
- revisar grupos de middleware;
- confirmar que la ruta esté registrada bajo `admin.web`, no `private.web`.

**Páginas públicas muestran demasiados datos:**
- revisar props del controlador;
- revisar relaciones eager-loaded en `$with` del modelo;
- revisar atributos appended;
- agregar un transformer/resource de Public.

**Comportamiento del calculador cambia inesperadamente:**
- confirmar el estatuto seleccionado;
- confirmar rangos de fecha/mes;
- confirmar la vigencia fiscal;
- confirmar filtros de tarifa;
- confirmar comportamiento del descuento de incentivo;
- confirmar disponibilidad de tasa de interés;
- inspeccionar los detalles del avalúo, no solo el total.

# Desarrollo Local

Este documento describe la configuración de desarrollo local de la rama 0.2.
No es una guía de despliegue — para eso ver [`despliegue.md`](./despliegue.md).

## Stack

**Backend:**

- PHP 8.5 o superior (las imágenes y CI usan 8.6);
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

### Asistente de desarrollo

`docker/dev/bin/dev` es el único asistente de desarrollo (bash puro y
autocontenido: no carga ningún otro archivo). Todos sus comandos aceptan
`--yes` para tomar los valores por defecto sin preguntar, que es también lo que
pasa cuando la entrada no es una terminal.

| Comando (receta `just`) | Qué hace |
|---|---|
| `docker/dev/bin/dev` (`just menu`) | Menú sobre todo lo de abajo, más up/down/estado/logs/shells |
| `docker/dev/bin/dev setup` (`just setup`) | Primera instalación: valores de `.env` (dominio, base de datos, Xdebug), composer, Sail con `proxy` y `dns`, clave, `migrate --seed` (solo el usuario admin), el emisor de identidad (`IDENTITY_ISSUER_ENABLED`, `IDENTITY_ISSUER_URL=http://<APP_DOMAIN>/accounts`, `identity:keys`), assets; luego ofrece Financiero y pregunta qué tenants crear (por defecto `test1 test2`) |
| `docker/dev/bin/dev financiero` (`just fin-setup`) | Financiero: rama, base de datos, Xdebug, multi-tenancy (activa por defecto si el checkout trae `register-tenant`), imagen, arranque, dependencias, `central-migrate` |
| `docker/dev/bin/dev tenant <slug>` (`just tenant <slug>`) | Un tenant en todas partes: `php artisan tenants:create <slug>` y `tenants:seed` en AMS, luego ofrece encender todos los feature flags del tenant (`tenants:feature`); con la tenancy de Financiero activa, una base `fin_<slug>` vacía y `register-tenant`; luego el puente y el SSO (abajo) |
| `docker/dev/bin/dev bridge <slug>` (`just bridge <slug>`) | Emite el token de servicio del tenant en AMS, corre `ams-configure` de Financiero (`--tenant` con tenancy), guarda el token entrante en el tenant de AMS y prueba ambas direcciones; `bridge check <slug>` solo prueba |
| `docker/dev/bin/dev sso <slug>` (`just sso <slug>`) | Con el emisor activo: `identity:link-office-users`, ofrece el cliente de Office (`identity:client --product=office`; Office queda entrando solo por el emisor), registra el cliente de Financiero y lo pasa a `identity-configure --tenant` sin imprimir el secreto (rotándolo si el cliente ya existía), fija `IDENTITY_ISSUER` de Financiero y ofrece `IDENTITY_MODE=idp` |

Un tenant solo necesita un slug: es su id y su subdominio en ambas apps, y
`tenants:create` completa el resto con datos de relleno (nombre
"Entidad de Prueba <Slug>", un NIT derivado del slug). `db:seed` ya no crea
ningún tenant. Cada paso se puede repetir: lo que ya existe se conserva.

Con `FINANCIERO_TENANCY_ENABLED=true` (compose lo pasa como `TENANCY_ENABLED`
de Financiero), los `DB_*` de Financiero apuntan a su registro central (la base
`financiero`) y cada tenant tiene su propia base de datos y sus propios tokens
del puente en el registro; la URL de AMS (`AMS_SCHEME/HOST/PORT` en
`financiero/.env`) es compartida. La base de Financiero de un tenant nuevo está
vacía: sus páginas necesitan un esquema para funcionar.

La rama `main` de Financiero llama a AMS bajo `/office/api/financiero`, que AMS
sirve desde la rama entity-portals del stack; en `main` de AMS (que sirve
`/private/api/financiero`) la prueba del puente reporta esa diferencia en vez
de fallar en silencio. `master` de Financiero coincide con `main` de AMS.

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

`docker/dev/bin/dev tenant <slug>` crea un tenant en AMS (y en Financiero) y
conecta su puente; ver Asistente de desarrollo. Por sí sola, la parte de AMS es:

```bash
php artisan tenants:create test1            # tenant + dominio test1, base creada y migrada
php artisan tenants:seed --tenants=test1    # usuarios de prueba y datos de predial
```

`tenants:create` también le da al tenant su entidad, como Admin. El usuario de
Office sembrado es `prueba` (funcionario@ams.com). En Admin, el asistente de
entidades (**Entidades → Crear entidad**, `/admin/entities/create`) crea una
entidad junto con un tenant nuevo y su subdominio, y **Tenants → Create** sigue
creando un tenant solo; ambos corren los mismos eventos de tenancy (creación y
migración de la base). Cada tenant recibe su entidad al crearse, activa y con
Office y Counter habilitados; si las rutas de los portales responden 404,
revísala en `/admin/entities`. Office (funcionarios) vive en `/office/...` y Counter
(ciudadanía) en `/`.

**No probar rutas tenant solo en el dominio central.** El middleware de tenancy
es parte del comportamiento y no se inicializará en el dominio central. Los
subdominios de tenant (`<tenant>.ams.localtest.me`) funcionan sin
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
- verificar que las migraciones del tenant hayan corrido;
- si responden 404, verificar que el tenant tenga una entidad activa con el
  portal (Office o Counter) habilitado (`EnsurePortalIsEnabled`).

**Rutas Admin inicializan tenancy inesperadamente:**
- revisar el registro de rutas en `bootstrap/app.php`;
- revisar grupos de middleware;
- confirmar que la ruta esté registrada bajo `admin.web`, no `office.web`.

**Páginas de Counter muestran demasiados datos:**
- revisar props del controlador;
- revisar relaciones eager-loaded en `$with` del modelo;
- revisar atributos appended;
- agregar un transformer/resource de Counter.

**Comportamiento del calculador cambia inesperadamente:**
- confirmar el estatuto seleccionado;
- confirmar rangos de fecha/mes;
- confirmar la vigencia fiscal;
- confirmar filtros de tarifa;
- confirmar comportamiento del descuento de incentivo;
- confirmar disponibilidad de tasa de interés;
- inspeccionar los detalles del avalúo, no solo el total.

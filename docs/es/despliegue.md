# Despliegue

AMS usa una imagen Docker de FrankenPHP y requiere tres procesos en ejecución
permanente: **web**, **worker de colas** y **scheduler**. Los tres corren desde
la misma imagen con distintos entrypoints. Este documento cubre el despliegue
general con orientación específica para Coolify.

---

## Visión General de la Imagen

El Dockerfile de producción está en `docker/deploy/Dockerfile`. Es un build
multi-etapa:

1. **Etapa vendor** (`php:8.4-fpm-alpine`): instala extensiones PHP y
   dependencias Composer, corre `php artisan wayfinder:generate`, instala
   Node/npm y construye los assets del frontend con `npm run build`.
2. **Etapa final** (`dunglas/frankenphp:php8.4-alpine`): copia vendor y assets
   compilados de la etapa 1, copia el código fuente, cachea vistas con
   `php artisan view:cache`, instala WeasyPrint y Puppeteer/Chromium para la
   generación de PDFs.

El servidor web es **Caddy** empaquetado en FrankenPHP (`docker/deploy/Caddyfile`).
`auto_https off` está configurado — la terminación TLS se espera en la capa de
proxy inverso (Coolify/Traefik).

---

## Entorno de Build

Las etapas del Docker build hacen `COPY .env.example .env` antes de correr
`php artisan wayfinder:generate` y `npm run build`, solo para que el
framework tenga algo desde donde arrancar durante el build. `.env.example`
es un archivo estático y versionado, sin valores específicos de entorno ni
secretos — la misma imagen se compila una sola vez y se despliega en todos
los entornos; nada en el paso de build depende ya del entorno.

El código frontend que necesita un valor de runtime que el navegador no
puede ver por sí solo (los datos de conexión de broadcasting/Pusher) **no**
pasa por la sustitución en tiempo de build de `VITE_*` de Vite. En cambio,
se renderiza en la página en tiempo de request desde la configuración de
PHP, de la misma forma en que la directiva `@routes` de Ziggy inyecta
`window.Ziggy`: `resources/views/public.blade.php` renderiza
`window.BroadcastConfig` desde `App\Shared\Services\BroadcastConfig::forClient()`,
que lee `config('broadcasting.connections.pusher.*')` — las mismas
variables de entorno `PUSHER_*` de runtime listadas abajo, sin necesidad de
copias `VITE_PUSHER_*` separadas. `resources/js/public.ts` lee
`window.BroadcastConfig` para construir `Echo`/`Pusher`, así que un entorno
de preview o staging con un dominio distinto solo necesita sus variables de
entorno `PUSHER_HOST`/`PUSHER_*` configuradas en Coolify — no hay que
reconstruir la imagen para eso.

---

## Variables de Entorno en Runtime

Configurar en Coolify (o la plataforma de despliegue) en runtime. El entrypoint
de la app corre `php artisan config:cache` al arrancar usando estos valores.

### Requeridas

| Variable | Notas |
|---|---|
| `APP_NAME` | `AMS` o `AMS (Staging)` |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | Generar con `php artisan key:generate --show` |
| `APP_URL` | URL completa con esquema: `https://ams.ejemplo.com` |
| `APP_DOMAIN` | **Dominio sin esquema:** `ams.ejemplo.com` — es el dominio central de tenancy. Los subdominios tenant se derivan de este. |
| `DB_HOST` | Host de MariaDB |
| `DB_PORT` | `3306` |
| `DB_DATABASE` | Nombre de la base de datos central |
| `DB_USERNAME` | Usuario de la base de datos |
| `DB_PASSWORD` | Contraseña de la base de datos |
| `REDIS_HOST` | Host de Valkey/Redis |
| `REDIS_PASSWORD` | Auth de Redis (si está configurado) |
| `REDIS_PORT` | `6379` |

### Fuertemente Recomendadas para Producción

| Variable | Valor recomendado |
|---|---|
| `CACHE_DRIVER` | `redis` |
| `QUEUE_CONNECTION` | `redis` |
| `SESSION_DRIVER` | `redis` |
| `SESSION_LIFETIME` | `120` (minutos) |
| `LOG_CHANNEL` | `stderr` (Coolify captura stdout/stderr) |
| `LOG_LEVEL` | `error` |

### Observabilidad (Deshabilitadas por Defecto)

| Variable | Notas |
|---|---|
| `TELESCOPE_ENABLED` | `false` — habilitar solo para depuración; protegido por auth admin en `/admin/telescope` |
| `PULSE_ENABLED` | `false` — habilitar para dashboards de monitoreo en `/admin/pulse` |

### Correo

| Variable | Notas |
|---|---|
| `MAIL_MAILER` | `smtp` u otro driver |
| `MAIL_HOST` | Host SMTP |
| `MAIL_PORT` | Puerto SMTP |
| `MAIL_FROM_ADDRESS` | Dirección remitente |
| `MAIL_FROM_NAME` | Nombre remitente |

### Broadcasting (Soketi)

Requerido si las funcionalidades en tiempo real están activas:

| Variable | Notas |
|---|---|
| `PUSHER_APP_ID` | App ID de Soketi |
| `PUSHER_APP_KEY` | App key de Soketi |
| `PUSHER_APP_SECRET` | App secret de Soketi |
| `PUSHER_HOST` | Host de Soketi |
| `PUSHER_PORT` | `6001` |
| `PUSHER_SCHEME` | `http` (TLS termina upstream) |

### Puente Legacy Financiero (si está activo)

| Variable | Notas |
|---|---|
| `FINANCIERO_APP_HOST` | Host del servicio Financiero paralelo |
| `FINANCIERO_APP_SCHEME` | `https` en producción |
| `FINANCIERO_DB_HOST` | Host de la BD de Financiero |
| `FINANCIERO_DB_DATABASE` | Nombre de la BD de Financiero |
| `FINANCIERO_DB_USERNAME` | Usuario de la BD de Financiero |
| `FINANCIERO_DB_PASSWORD` | Contraseña de la BD de Financiero |

---

## Los Tres Procesos

Los tres procesos usan la misma imagen Docker y difieren solo en su entrypoint.
En Coolify, crear tres servicios (o usar `docker compose` con tres definiciones
de servicio).

| Proceso | Entrypoint | Réplicas |
|---|---|---|
| Web | `/entrypoints/app.sh` | 1+ (escalar según carga) |
| Worker de colas | `/entrypoints/queue.sh` | 1+ (escalar según throughput) |
| Worker de schedule | `/entrypoints/schedule.sh` | **exactamente 1 — no escalar** |

Cada entrypoint llama a `base.sh` primero, que:

1. asegura que el directorio de trabajo sea `/app`;
2. crea el symlink `public/storage` si no existe;
3. corre `php artisan config:clear && php artisan config:cache`.

### En Coolify — Múltiples Servicios desde una Imagen

En Coolify, configurar una aplicación con `docker/deploy/Dockerfile` como
fuente de build, luego crear servicios adicionales para queue y scheduler
usando la misma imagen y sobreescribiendo el comando de inicio:

- **Web:** sin override (usa el `ENTRYPOINT` del Dockerfile)
- **Queue:** override con `/entrypoints/queue.sh`
- **Schedule:** override con `/entrypoints/schedule.sh`

Alternativamente, usar un despliegue de Docker Compose en Coolify con tres
servicios que compartan la misma imagen compilada.

---

## Configuración de Base de Datos

### Base de Datos Central

Antes del primer despliegue, crear la base de datos central y correr las
migraciones centrales:

```bash
php artisan migrate --path=database/migrations
```

Crear el usuario administrador inicial:

```bash
php artisan app:create-admin-user
```

### Bases de Datos Tenant

Las bases de datos tenant se crean automáticamente cuando un tenant es
aprovisionado desde el panel de Admin. El ciclo de vida:

1. El Admin crea un tenant y asigna un dominio en la UI de Admin.
2. Se dispara un evento `TenantCreated`.
3. El pipeline de tenant crea la base de datos y corre las migraciones tenant
   desde `database/migrations/tenant/`.

Las bases de datos tenant siguen el patrón de nombre: `tenant_<ulid>`.

**No crear bases de datos tenant manualmente.** Dejar que el ciclo de vida de
tenancy lo gestione para asegurar que las migraciones corran correctamente.

### Migraciones Después de un Despliegue

Después de desplegar una nueva versión, correr:

```bash
# Esquema central
php artisan migrate --force

# Esquemas tenant (corre migraciones para todos los tenants)
php artisan tenants:migrate --force
```

En Coolify, estos pueden configurarse como hooks post-despliegue o correrse
manualmente desde el panel de terminal.

---

## Multi-Tenancy y Enrutamiento de Dominios

`APP_DOMAIN` es el dominio central. El middleware de tenancy compara el host
de la request entrante contra `config('tenancy.central_domains')`, que se
deriva de `APP_DOMAIN`.

- Requests a `APP_DOMAIN` → rutas Admin y centrales.
- Requests a subdominios de `APP_DOMAIN` → rutas Private y Public del tenant.

En Coolify, todos los subdominios tenant deben enrutarse a la misma aplicación.
El enfoque típico es un registro DNS wildcard (`*.ams.ejemplo.com → IP del servidor`)
y un dominio wildcard configurado en la aplicación de Coolify, con el proxy
(Traefik) enviando todas las requests coincidentes al contenedor de AMS.

Configurar en Coolify:

- Dominio principal: `ams.ejemplo.com`
- Dominio adicional: `*.ams.ejemplo.com` (wildcard)

Ambos deben apuntar al mismo servicio/aplicación en Coolify.

---

## Almacenamiento

El directorio `storage/` debe ser escribible por el proceso web. En Docker,
está dentro del contenedor por defecto.

Para uploads persistentes entre reinicios del contenedor, montar un volumen
en `/app/storage/app`. En Coolify, agregar un volumen persistente para esa ruta.

El entrypoint crea automáticamente el symlink `public/storage` al arrancar.

---

## Workers de Colas

Los workers de colas procesan jobs despachados por operaciones tenant:

- generación masiva de facturas;
- generación masiva de estados de cuenta;
- importaciones de datos DFU;
- aprovisionamiento de bases de datos tenant (en pipelines de producción).

Configuración por defecto del worker:

```sh
php artisan queue:work --sleep=3 --tries=3
```

Ajustar `--tries` y `--timeout` según el job más largo esperado. Los jobs de
generación masiva pueden tomar varios minutos para tenants grandes.

Para gestionar jobs fallidos:

```bash
php artisan queue:failed
php artisan queue:retry all
```

---

## Checklist Post-Despliegue

Después de cada despliegue a producción:

- [ ] Confirmar `APP_ENV=production` y `APP_DEBUG=false`.
- [ ] Confirmar que `APP_DOMAIN` coincide exactamente con el dominio central
  real (sin barra final, sin esquema).
- [ ] Confirmar `QUEUE_CONNECTION=redis` y `SESSION_DRIVER=redis`.
- [ ] Correr migraciones centrales: `php artisan migrate --force`.
- [ ] Correr migraciones tenant: `php artisan tenants:migrate --force`.
- [ ] Confirmar que el proceso worker de colas está corriendo.
- [ ] Confirmar que el proceso scheduler está corriendo (solo una instancia).
- [ ] Verificar login de Admin en `https://APP_DOMAIN/admin/login`.
- [ ] Verificar login del funcionario en `https://<subdominio>.APP_DOMAIN/login`.
- [ ] Verificar que la descarga de un PDF funciona (WeasyPrint y DOMPDF requieren
  el entorno de runtime correcto).
- [ ] Confirmar `TELESCOPE_ENABLED=false` salvo que se esté depurando activamente.

---

## Secuencia de Configuración Inicial

1. Compilar la imagen Docker desde `docker/deploy/Dockerfile` (sin entradas
   de build específicas por entorno).
2. Iniciar la infraestructura (MariaDB, Valkey/Redis, Soketi).
3. Ejecutar el contenedor **web**, que corre `base.sh` y cachea la configuración.
4. Correr migraciones centrales: `php artisan migrate --force`.
5. Crear usuario admin: `php artisan app:create-admin-user`.
6. Iniciar los contenedores de **queue** y **scheduler**.
7. Iniciar sesión en Admin, crear el primer tenant y dominio.
8. Verificar que el aprovisionamiento del tenant creó la base de datos tenant.
9. Verificar que las rutas Private y Public son accesibles bajo el subdominio tenant.

---

## Actualización de Versiones

En cada release:

1. Compilar y publicar la nueva imagen.
2. Coolify detecta la nueva imagen o es disparado por un webhook.
3. Coolify redespliega los servicios web, queue y scheduler.
4. `base.sh` limpia y reconstruye el caché de configuración al arrancar.
5. Después de que los contenedores estén saludables, correr las migraciones
   manualmente o mediante un hook post-despliegue.

Si un release incluye cambios de esquema, siempre correr las migraciones
**después** de que la nueva imagen esté en vivo, no antes, para evitar correr
código nuevo contra un esquema viejo.

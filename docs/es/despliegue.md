# Despliegue

AMS se distribuye como dos imágenes Docker construidas desde el mismo commit:

- **nodo app** (`ghcr.io/ideal10/ams-app`): el servidor web FrankenPHP y los
  workers de colas bajo supervisord. Se ejecuta como N réplicas detrás del
  balanceador de carga.
- **nodo schedule** (`ghcr.io/ideal10/ams-schedule`): corre las migraciones al
  arrancar y luego el scheduler. Exactamente uno por entorno.

Este documento cubre el despliegue general con orientación específica para
Coolify.

---

## Visión General de la Imagen

El Dockerfile de producción está en `docker/deploy/Dockerfile`. Un solo build
multi-etapa produce ambas imágenes:

1. **php** (`dunglas/frankenphp:php8.6-alpine`): las extensiones PHP,
   compiladas una sola vez y compartidas por las demás etapas. Las imágenes de
   PHP 8.6 no traen PECL, así que `redis` se compila desde la versión publicada
   de phpredis (`PHPREDIS_VERSION`). La imagen
   también incluye el CLI `php`.
2. **vendor**: `composer install --no-dev` y autoloader optimizado.
3. Target **schedule**: solo código fuente y `vendor/`, sin Node, y con el
   health check de la imagen base desactivado (allí no corre servidor web).
4. Target **app**: código fuente, `vendor/`, supervisord, y Node 26 del
   repositorio de Alpine con `npm ci` para el build de arranque. Los PDFs los
   genera dompdf, que solo necesita la extensión `gd`, así que la imagen no
   lleva navegador. El único binario de PDF es `qpdf`, que une los PDFs de
   las facturas persuasivas en `bundle.pdf` (`GenerateMassPersuasiveInvoiceDocuments`)
   sin mantener abiertos todos los archivos, de modo que las corridas grandes
   no superan el `ulimit -n` del contenedor.

El servidor web es **Caddy** empaquetado en FrankenPHP (`docker/deploy/Caddyfile`).
`auto_https off` está configurado — la terminación TLS se espera en la capa de
proxy inverso (Coolify/Traefik).

---

## Build del Frontend al Arrancar

Las imágenes **no llevan configuración por entorno**: no hay `.env` en tiempo
de build. Wayfinder incrusta el dominio central en las URLs de las rutas admin
y Vite incrusta cada valor `VITE_*`, así que un nodo app construye ambos al
arrancar, con las variables de runtime de su entorno:

1. `php artisan wayfinder:generate`
2. `npm run build` (las dependencias ya están en la imagen; nada se instala al
   arrancar). También construye el bundle de renderizado en servidor del Sitio,
   `bootstrap/ssr/ssr.js`, que sirve el programa `ssr` (`inertia:start-ssr`)
   para los títulos y las vistas previas de enlaces. Si se detiene, o no responde
   en tres segundos, las páginas se dibujan en el navegador. supervisord levanta
   uno que se detuvo.

Las páginas de Admin importan las rutas del Sitio, que solo existen en un
dominio listado en `APP_SITE_DOMAINS`. Sin un dominio así el build no puede
terminar, por lo que el nodo app se detiene de inmediato y lo dice
(`entrypoints/require-site-domain.sh`).

El servidor web arranca solo después del build, así que un nodo pasa su health
check únicamente cuando sus assets existen. Todas las réplicas de un commit
generan los mismos archivos con los mismos hashes, por lo que una página
servida por un nodo puede cargar sus assets desde otro. Esto permite promover a
producción exactamente el digest probado en staging (ver
[Flujo de Release](#flujo-de-release)).

### Posible Evolución: Build Único, Sin Build al Arrancar

El build al arrancar es un compromiso deliberado. Hace más lento el arranque de
un nodo y mantiene Node y `node_modules` en la imagen `app`. Existe solo porque
dos tipos de valor llegan al bundle en tiempo de build. Ambos pueden pasar a
runtime, lo que convertiría la imagen en un artefacto de build único, sin
`.env` y sin paso de arranque. **No está implementado**; es la dirección
prevista si el build al arrancar se vuelve un problema.

| Valor en build hoy | Dónde se incrusta | Reemplazo en runtime |
|---|---|---|
| `VITE_PUSHER_*` | `resources/js/counter.ts` | `App\Services\BroadcastConfig::forClient()` renderiza `window.BroadcastConfig` en los layouts Blade, leído de `config('broadcasting.connections.pusher.*')` (las mismas variables `PUSHER_*` de runtime) |
| `VITE_APP_NAME` | `resources/js/shared/composables/useAppName.ts` | `App\Services\AppConfig::forClient()` renderiza `window.AppConfig`, igual que `@routes` de Ziggy renderiza `window.Ziggy` |
| Dominio central en las rutas admin de Wayfinder | `resources/js/{actions,routes}/**` generados | ver abajo |

Wayfinder escribe el dominio de toda ruta registrada con `->domain()` en su URL
generada (`//<dominio>/admin/...`). Solo las rutas admin están ligadas a un
dominio (`bootstrap/app.php` recorre `tenancy.central_domains`); las rutas
de Office y Counter generan URLs sin host. Catorce archivos Vue de admin importan
esas acciones y las páginas admin solo se sirven desde el host central, así que
una URL `/admin/...` sin host se comporta igual. La forma preferida es
registrar las rutas admin **sin** `->domain()` mientras corre
`wayfinder:generate` (un interruptor solo de build en `bootstrap/app.php`), de
modo que las URLs generadas no lleven dominio y la restricción en runtime
quede intacta. Quitar el dominio de los archivos generados con `sed` es más
simple pero frágil, porque `@laravel/vite-plugin-wayfinder` los regenera
durante `npm run build`. Si se usa, ejecutarlo después de la generación
sobrescribiendo la opción `command` del plugin.

Puntos por definir al implementarlo:

- Proteger la configuración de Echo cuando no hay clave de Pusher, en lugar de
  pasar una clave vacía.
- Decidir el valor por defecto del nombre de la app (`AMS` o `FinancieroAMS`).
- El build aún necesita un `.env` que arranque: `COPY .env.example .env`, un
  archivo estático sin valores específicos de entorno.
- Agregar una prueba de que el bundle compilado y las rutas generadas no
  contienen dominio.
- Quitar `VITE_*` de las plantillas de entorno y de las variables de
  [Frontend](#frontend-leídas-por-el-build-al-arrancar), y eliminar los pasos
  `wayfinder:generate` y `npm run build` de `app-node.sh`.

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
| `APP_DOMAIN` | **Dominio sin esquema:** `ams.ejemplo.com` — es el dominio central de tenancy. Los subdominios tenant se derivan de este. Se pueden separar varios dominios centrales con comas; `APP_SUBDOMAIN_TENANCY_DOMAINS` limita los que resuelven tenants y `APP_ADMIN_DOMAINS` los que sirven Admin (por defecto todos; los demás redirigen su raíz al primer dominio de Admin). |
| `APP_SITE_DOMAINS` | Dominios de Admin que además sirven el sitio IDEAL.10 (inicio, `/nosotros`, `/contacto`, `/entidades`, ...). **Obligatoria en el nodo app**, incluso antes del cambio desde ideal-10.com: al menos uno debe ser un dominio que sirva Admin (de `APP_ADMIN_DOMAINS`, o de `APP_DOMAIN` si aquella no está definida). Un dominio listado sirve el sitio en `/` en lugar de la página de bienvenida de AMS. Separados por comas. |
| `DB_HOST` | Host de MariaDB |
| `DB_PORT` | `3306` |
| `DB_DATABASE` | Nombre de la base de datos central |
| `DB_USERNAME` | Usuario de la base de datos |
| `DB_PASSWORD` | Contraseña de la base de datos |
| `REDIS_HOST` | Host de Valkey/Redis |
| `REDIS_PASSWORD` | Auth de Redis (si está configurado) |
| `REDIS_PORT` | `6379` |
| `CACHE_DRIVER` | `redis` — todas las réplicas app deben ver la misma caché |
| `SESSION_DRIVER` | `redis` — una petición puede llegar a cualquier réplica |
| `QUEUE_CONNECTION` | `redis` — el worker de cualquier réplica puede tomar un job |

### Ajustes por Nodo

| Variable | Nodo | Notas |
|---|---|---|
| `RUN_MIGRATIONS` | schedule | `true` corre `migrate --force` y `tenants:migrate --force` antes de iniciar el scheduler. Nunca en nodos app. |
| `QUEUE_WORKERS` | app | Procesos worker de colas por réplica, por defecto `1` |
| `QUEUE_MEMORY_LIMIT` | app | `memory_limit` de PHP para cada worker de colas, por defecto `2G` |
| `QUEUE_TRIES` | app | `queue:work --tries` para jobs sin `$tries` propio, por defecto `3` |
| `BRIDGE_WORKERS` | app | Workers de la cola `financiero` por réplica, por defecto `2` |

### Frontend (leídas por el build al arrancar)

| Variable | Valor |
|---|---|
| `VITE_APP_NAME` | Normalmente `${APP_NAME}` |
| `VITE_PUSHER_APP_KEY` | `${PUSHER_APP_KEY}` |
| `VITE_PUSHER_HOST` | Host público de Soketi, como lo alcanza el navegador |
| `VITE_PUSHER_PORT` | `${PUSHER_PORT}` |
| `VITE_PUSHER_SCHEME` | `${PUSHER_SCHEME}` |
| `VITE_PUSHER_APP_CLUSTER` | `${PUSHER_APP_CLUSTER}` |

### Recomendadas

| Variable | Valor recomendado |
|---|---|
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
| `MAIL_USERNAME` | Usuario SMTP |
| `MAIL_PASSWORD` | Contraseña SMTP |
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
| `FINANCIERO_APP_PORT` | Puerto del servicio Financiero (`443` con `https`) |
| `FINANCIERO_DB_HOST` | Host de la BD de Financiero |
| `FINANCIERO_DB_DATABASE` | Nombre de la BD de Financiero |
| `FINANCIERO_DB_USERNAME` | Usuario de la BD de Financiero |
| `FINANCIERO_DB_PASSWORD` | Contraseña de la BD de Financiero |

### Emisor de identidad (SSO, apagado por defecto)

AMS puede ser el único emisor OpenID Connect que inicia la sesión del personal en Financiero y los demás productos (`docs/plans/ideal10-oauth-sso.md`). Llega apagado: sin `IDENTITY_ISSUER_ENABLED` no existe ninguna ruta del emisor.

| Variable | Notas |
|---|---|
| `IDENTITY_ISSUER_ENABLED` | `true` sirve el emisor. Por defecto `false` |
| `IDENTITY_ISSUER_URL` | Identificador del emisor y dónde se sirve, p. ej. `https://accounts.ideal-10.com` (también sirve una ruta como `https://ideal-10.com/accounts`). Agregue el host a `APP_DOMAIN` |
| `IDENTITY_ISSUER_PRIVATE_KEY` | Llave privada RSA (PEM, `\n` para los saltos de línea) que firma los ID tokens. Sin ella se lee de `IDENTITY_ISSUER_PRIVATE_KEY_PATH` (por defecto `storage/app/private/identity/issuer-private.pem`, que escribe `php artisan identity:keys`). Con más de un nodo app use la variable, para que todos firmen con la misma llave |
| `IDENTITY_CODE_TTL`, `IDENTITY_TOKEN_TTL` | Segundos que viven un código de autorización (60 por defecto) y un token de acceso/ID (3600 por defecto) |
| `IDENTITY_NUMBERS_PER_IP_PER_DAY` | Números de identificación que se pueden registrar en un día desde una IP (300 por defecto). Súbalo por un día si una entidad grande se registra desde una sola dirección |

Clientes: `php artisan identity:client {entidad}` registra el Financiero de la entidad e imprime sus valores `IDENTITY_*` y la línea de `identity-configure` para ejecutar allá (admite varias entidades a la vez). Ejecutarlo de nuevo conserva las direcciones y el secreto, y un cliente revocado sigue revocado hasta usar `--rotate-secret`; `php artisan identity:link-office-users {entidad}` crea cuentas centrales para los usuarios de Office de la entidad.

Office: `php artisan identity:client {entidad} --product=office` pasa la Office de la entidad a ingresar con IDEAL.10. Su página de ingreso va directo al emisor (quien ya tiene sesión allí entra sin pulsar nada; solo un ingreso fallido muestra una página), se rechazan los ingresos con contraseña y no hay formulario de respaldo; `--revoke` la devuelve a su ingreso propio. Vincule antes a los usuarios de Office (`identity:link-office-users`), o nadie podrá ingresar. Office canjea sus códigos dentro del mismo proceso, así que no necesita valores. La URI de regreso es `{URL de Office}/sso/callback`; use `--redirect-uri` si la entidad se abre en otro host.

Contraseñas: las personas crean o cambian su contraseña central con un enlace que envía `{IDENTITY_ISSUER_URL}/password/forgot`. Toda cuenta activa lo recibe al escribir su correo; la página responde igual si el correo no existe. Necesita una configuración `MAIL_*` que funcione.

Registro: el personal crea su propia cuenta en `{IDENTITY_ISSUER_URL}/register` con un correo verificado y su número de identificación. «Sus entidades» muestra dónde ese número es un usuario activo de Financiero, y cada entidad se verifica una sola vez con el usuario y la contraseña anteriores de Financiero. AMS los comprueba en el momento con ese Financiero, solo por `https`, y nunca los guarda. Mientras la persona no esté vinculada a un usuario, ese Financiero no la deja entrar.

Antes de cambiar una entidad:

1. `php artisan identity:client {entidad}` e `identity-configure` en su Financiero, con la línea que imprime. AMS y ese Financiero usan el mismo secreto para la importación y la comprobación, así que un cliente registrado antes de esta versión necesita `--rotate-secret`.
2. `php artisan identity:import-financiero-users {entidad} --dry-run` y luego sin esa opción: lee los usuarios de la entidad y la abre al registro. El programador actualiza cada hora las entidades abiertas (`--refresh`).
3. Quien administra la entidad se registra y verifica primero.

Aprobaciones: quien no puede verificar pide la aprobación, y un operador decide en Admin → Financiero → Acceso a Financiero. El permiso `identity-access.update` puede dar acceso al Financiero de cualquier entidad: déselo a pocas personas. Deshacer un vínculo no cierra una sesión de Financiero ya abierta: para eso la entidad desactiva el usuario.

Soporte: `php artisan identity:support {correo} --grant` crea la única cuenta compartida, que entra a todos los Financiero como el usuario 1; `--send-link` envía el enlace para elegir su contraseña (16 caracteres o más) y `--revoke` la retira. Use `--send-link` de nuevo cada vez que alguien deje el equipo: también cierra sus sesiones. Cada ingreso queda en Admin → Auditoría.

---

## Tipos de Nodo

| Nodo | Imagen | Ejecuta | Réplicas |
|---|---|---|---|
| App | `ams-app` | supervisord: `web` (FrankenPHP), `queue` (`queue:work` × `QUEUE_WORKERS`), `bridge` (la cola `financiero` × `BRIDGE_WORKERS`) y `ssr` (`inertia:start-ssr`) | N, detrás del balanceador |
| Schedule | `ams-schedule` | migraciones (si `RUN_MIGRATIONS=true`), luego `schedule:work` | **exactamente 1** |

Ambos entrypoints cargan `docker/deploy/entrypoints/base.sh`, que valida las
variables requeridas, crea los directorios de storage y el symlink
`public/storage`, y reconstruye el caché de configuración. Luego el nodo app
construye el frontend (ver [Build del Frontend al Arrancar](#build-del-frontend-al-arrancar))
e inicia supervisord.

Cada comando programado declara `onOneServer()`: aunque existiera un segundo
scheduler (un servicio escalado o un despliegue superpuesto), el mismo comando
no corre dos veces en el mismo minuto. El lock se toma en la caché Redis
compartida.

`/up` es el health check: `200 {"status":"up"}`, o `500` cuando falla un
listener de `DiagnosingHealth`. La imagen app lo declara como su `HEALTHCHECK`
de Docker.

### En Coolify — Stack Docker Compose

`docker/deploy/compose.yaml` es el stack de referencia para un entorno.
Desplegarlo como recurso **Docker Compose** en Coolify:

- `app`: `ghcr.io/ideal10/ams-app:${AMS_TAG}` con `APP_REPLICAS` réplicas
  (Traefik balancea las peticiones entre ellas);
- `schedule`: `ghcr.io/ideal10/ams-schedule:${AMS_TAG}` con
  `RUN_MIGRATIONS=true`;
- un volumen `storage` montado en `/app/storage` en ambos.

`app` se reinicia solo cuando termina con un error (por ejemplo, si Redis no estaba cuando
arrancó). `schedule` no: migra al arrancar, así que después de una migración fallida lo
intentaría otra vez en un ciclo. Hay que iniciarlo a mano si la base de datos no estaba o si
el servidor se reinició. Coolify tiene su propio ajuste de reinicio: confirmar que coincida.

El stack le da 180 segundos a un nodo para detenerse (`stop_grace_period`), así
los jobs en curso alcanzan a terminar. Si Coolify no usa este archivo, configurar
ese tiempo de parada en su panel.

`AMS_TAG` es `staging` o `production`, los tags flotantes que mueve CI. MariaDB,
Valkey y Soketi siguen siendo los servicios existentes del entorno. Soketi no
se replica: los nodos app solo llaman su API HTTP, así que una instancia sirve a
cualquier número de nodos.

---

## Configuración de Base de Datos

### Base de Datos Central

Antes del primer despliegue, crear la base de datos central vacía. El nodo
schedule corre las migraciones centrales al arrancar (ver
[Migraciones en Cada Despliegue](#migraciones-en-cada-despliegue)).

Luego crear el usuario administrador inicial desde un nodo app:

```bash
php artisan app:create-admin-user {name} {username} {password}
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

### Migraciones en Cada Despliegue

El nodo schedule corre ambas en cada arranque cuando `RUN_MIGRATIONS=true`:

```bash
php artisan migrate --force          # esquema central
php artisan tenants:migrate --force  # el esquema de cada tenant
```

Corren en el nodo schedule porque es el único singleton: `tenants:migrate` no
toma lock, así que nodos app replicados competirían entre sí. Staging corre cada
migración antes que producción. Si una migración falla, el contenedor termina
en vez de iniciar el scheduler sobre un esquema a medio migrar, y Coolify
reporta el despliegue fallido.

---

## Multi-Tenancy y Enrutamiento de Dominios

`APP_DOMAIN` es el dominio central. El middleware de tenancy compara el host
de la request entrante contra `config('tenancy.central_domains')`, que se
deriva de `APP_DOMAIN`.

- Requests a `APP_DOMAIN` → rutas Admin y centrales. `/` es la página de
  bienvenida de AMS, o el inicio del sitio IDEAL.10 cuando el dominio está en
  `APP_SITE_DOMAINS`.
- Requests a subdominios de `APP_DOMAIN` → rutas del portal Office
  (funcionarios, bajo `/office/...`) y del portal Counter (ciudadanía, sin
  prefijo) del tenant.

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

`/app/storage` guarda uploads, documentos generados y los archivos de cada
tenant (el `FilesystemTenancyBootstrapper` de stancl le agrega un sufijo por
tenant). Con varias réplicas app, un archivo escrito por un nodo debe ser
legible por los demás, así que hay que montar **un volumen persistente en
`/app/storage` en cada réplica app y en el nodo schedule**. Al arrancar,
`base.sh` crea dentro de él los directorios que Laravel espera y el symlink
`public/storage`.

Un volumen compartido asume que todos los nodos corren en un mismo host de
Coolify. Repartir nodos entre hosts exigiría mover los uploads a un storage
compatible con S3.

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

Lo que AMS envía a Financiero tiene su propia cola y su propio worker, así que nada de lo
anterior lo retrasa (ver [el puente](puente-financiero.md#registro-de-contabilizaciones)).
Sin este worker no llega nada a Financiero:

```sh
php artisan queue:work --queue=financiero --timeout=60 --sleep=1 --tries=1
```

Ajustar `--tries` y `--timeout` según el job más largo esperado. Los jobs de
generación masiva pueden tomar varios minutos para tenants grandes.

Para gestionar jobs fallidos:

```bash
php artisan queue:failed
php artisan queue:retry all
```

### Vaciar las Colas Antes de un Despliegue

El contenedor nuevo detiene los workers del anterior, y un job general que siga corriendo a
los 60 segundos se corta. Queda reservado y solo vuelve a correr después de
`REDIS_QUEUE_RETRY_AFTER`, unas tres horas más tarde. Por eso, antes de cada despliegue a
producción, cerrar AMS y vaciar **ambas** colas desde un nodo app:

```bash
php artisan down --retry=60 --secret=UN_VALOR_LARGO
php -d memory_limit=2G artisan queue:work --queue=default --stop-when-empty --force --tries=3 --timeout=10850
php artisan queue:work --queue=financiero --stop-when-empty --force --tries=1 --timeout=60
php artisan queue:monitor redis:default,redis:financiero
```

- Un comando por cola: la cola nunca intenta dos veces un job enviado a Financiero.
- `--force` es necesario porque en mantenimiento los workers no toman jobs.
- Repetirlos hasta que `default` quede en `0`. También cuenta lo que otro worker esté
  ejecutando: hay que esperarlo.
- `financiero` puede conservar lo que espera su próximo intento mientras un Financiero no
  responde. Se puede seguir: esas contabilizaciones están en la base de datos del tenant y el
  scheduler vuelve a encolar las que se pierdan.

Abrir de nuevo con `php artisan up` cuando terminen el despliegue y sus verificaciones.

---

## Checklist Post-Despliegue

Después de cada despliegue a producción:

- [ ] Confirmar `APP_ENV=production` y `APP_DEBUG=false`.
- [ ] Confirmar que `APP_DOMAIN` coincide exactamente con el dominio central
  real (sin barra final, sin esquema).
- [ ] Confirmar que `CACHE_DRIVER`, `SESSION_DRIVER` y `QUEUE_CONNECTION` son
  `redis`.
- [ ] Confirmar que el nodo schedule registró sus migraciones y está corriendo
  (solo una instancia).
- [ ] Confirmar que cada réplica app está saludable (`/up`) y sus workers `queue` y
  `bridge` corren.
- [ ] Ejecutar `php artisan inertia:check-ssr` en un nodo app.
- [ ] Solo en la versión que activa el registro de contabilizaciones para todos: con la
  cola vacía, ejecutar `treasury:backfill-financiero-postings` una vez, después de las
  migraciones y antes de que vuelvan el tráfico y los workers. Una prescripción o
  exoneración restaurada antes se enviaría como si nunca se hubiera contabilizado.
- [ ] Solo en la versión que cobra los documentos en pesos enteros, después del backfill
  anterior y antes de la versión de Financiero: ejecutar
  `treasury:freeze-document-amounts --dry-run`, revisar la lista con tesorería,
  ejecutarlo sin `--dry-run` y pedir a los funcionarios que anulen y expidan de nuevo los
  documentos que dejó sin tocar.
- [ ] Antes de desplegar un Financiero que hable el contrato del puente: una entidad que
  cobra el valor por recibo necesita el concepto 35 con su cuenta. Sin él, los mensajes de
  esa entidad se detienen en el primer comprobante que lo cobre. Ya desplegado,
  `financiero:doctor` nombra cada cuenta que falta.
- [ ] Después de desplegar Financiero: ingresar a él una vez por entidad, para que corran
  sus migraciones.
- [ ] Ejecutar `financiero:doctor`: ninguna línea dice `falla`. También dice si el worker
  `bridge` y el scheduler están vivos.
- [ ] Después de restaurar AMS o Financiero de una copia de seguridad: ejecutar
  `financiero:compare` antes de que alguien expida o recaude (ver
  [la guía de fallas](puente-financiero.md#guía-de-fallas)).
- [ ] Solo con el visto bueno del usuario para esa entidad:
  `financiero:past-data-report --out=<archivo>`, y luego las correcciones que apruebe el
  personal.
- [ ] Verificar login de Admin en `https://APP_DOMAIN/admin/login`.
- [ ] Verificar login del funcionario en `https://<subdominio>.APP_DOMAIN/login`.
- [ ] Verificar que la descarga de un PDF funciona (dompdf, con las fuentes PDF
  integradas Arial/Helvetica; no se necesitan fuentes del sistema).
- [ ] Confirmar `TELESCOPE_ENABLED=false` salvo que se esté depurando activamente.

---

## Secuencia de Configuración Inicial

1. Iniciar la infraestructura (MariaDB, Valkey/Redis, Soketi).
2. Crear el stack en Coolify desde `docker/deploy/compose.yaml` con las
   variables del entorno y el volumen de storage compartido.
3. Iniciar el nodo **schedule**: cachea la configuración y corre las
   migraciones centrales.
4. Iniciar las réplicas **app** y esperar a `/up`.
5. Crear el usuario admin desde un nodo app:
   `php artisan app:create-admin-user {name} {username} {password}`.
6. Iniciar sesión en Admin y crear el primer tenant y dominio. Su entidad se
   crea sola, activa y con Office y Counter habilitados; se ajusta en
   `/admin/entities` (sin entidad activa, `EnsurePortalIsEnabled` responde 404
   en las rutas web del tenant).
7. Verificar que el aprovisionamiento del tenant creó la base de datos tenant.
8. Verificar que las rutas de Office y Counter son accesibles bajo el subdominio tenant.

---

## Flujo de Release

`.github/workflows/deploy.yml` construye cada commit una sola vez y promueve las
mismas imágenes. Cada imagen se etiqueta `sha-<commit>`; `:staging` y
`:production` son tags flotantes que Coolify descarga y que CI mueve con
`docker buildx imagetools create`, que copia el manifiesto sin reconstruir.

| Disparador | Resultado |
|---|---|
| Push a `main` | Build de `ams-app` y `ams-schedule` como `sha-<commit>`, `:staging` apunta a ellas, se dispara el despliegue de staging en Coolify |
| Push de un tag `YYYY.M.N` | El commit etiquetado debe estar en `main` y ya construido. Se ejecutan los tests y, solo si pasan, `:production` y `:<tag>` apuntan a sus imágenes, se dispara el despliegue de producción en Coolify |
| Ejecución manual (`environment`, `ref`) | Redesplegar o revertir cualquier commit. En staging, una rama nunca construida se construye primero (preview de rama). En producción solo se aceptan commits de `main` ya construidos |

La suite de tests solo se ejecuta para tags de release. Las ramas, los pull
requests, los despliegues de staging y las ejecuciones manuales no la ejecutan,
así que hay que correr los tests localmente antes del merge.

Para publicar un release: merge a `main`, revisar staging y etiquetar ese commit:

```bash
git tag -a 2026.11.0 <commit> -m "2026.11.0" && git push origin 2026.11.0
```

Los releases usan calver: `YYYY.M.N`, donde `N` cuenta los releases del mes
empezando en 0 (sin ceros a la izquierda). El workflow solo acepta tags con esa
forma, así que los tags legados `v0.1.x` nunca pueden disparar una promoción.

El plan de GitHub no tiene entornos protegidos, así que hacer push del tag es el
paso de aprobación.

Para **revertir**, ejecutar manualmente el workflow Deploy con el tag o commit
anterior. Revertir solo mueve las imágenes. Las migraciones no se deshacen, así
que deben mantenerse compatibles con el release anterior.

Coolify se dispara con `/api/v1/deploy?tag=<tag de coolify>`. Los tags vienen de
las variables del repositorio `COOLIFY_STAGING_TAG` y `COOLIFY_PRODUCTION_TAG`,
ninguna con valor por defecto. Mientras `COOLIFY_STAGING_TAG` no esté definida,
un push a `main` construye y etiqueta las imágenes pero no redespliega staging.
Mientras `COOLIFY_PRODUCTION_TAG` no esté definida, una promoción mueve
`:production` sin redesplegar nada.

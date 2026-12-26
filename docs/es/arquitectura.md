# Arquitectura

AMS 0.2 está organizado en torno a portales y tenancy. El objetivo arquitectural
es evitar el patrón 0.1 donde Admin central, funcionarios tenant, páginas
públicas, lógica de tesorería y UI compartida vivían en carpetas de nivel
superior sin separación clara.

## Principios Arquitecturales

1. Separar primero por superficie de usuario.
2. Hacer que el comportamiento tenant sea tenant-aware por defecto.
3. Mantener el comportamiento de la plataforma central fuera de los grupos de rutas tenant.
4. Nombrar los conceptos de dominio de forma explícita.
5. Llevar los cálculos e integraciones a servicios, no a controladores.
6. Usar código compartido de forma intencional, no como basurero.
7. Dejar el código no migrado visiblemente en cuarentena.

## Límites de los Portales

### Admin

Admin es la consola central para administradores de la plataforma y operaciones
centrales.

| Aspecto | Valor |
|---|---|
| Namespace | `App\Http\Controllers`, `App\Models` (sin carpeta `app/Admin` propia) |
| Rutas | `routes/admin` |
| Grupo de middleware | `admin.web` |
| Guard de auth | `admin` |
| Vista raíz de Inertia | `resources/views/admin.blade.php` |
| Entry de frontend | `resources/js/admin.ts` |
| Árbol de frontend | `resources/js/admin` |

Responsabilidades actuales:

- página de bienvenida central, que lista las entidades activas;
- autenticación de administrador;
- shell del dashboard;
- CRUD de tenants y dominios;
- gestión de entidades (`/admin/entities`) y niveles de entidad
  (`/admin/entity-levels`), incluidos los interruptores de portal;
- la lista de tenants (`/admin/tenants`) y sus funcionalidades
  (`/admin/funcionalidades`);
- usuarios administradores centrales;
- el ejecutor de comandos (`/admin/command-runs`).

#### Tenants y funcionalidades

- Entidades → Tenants lista cada tenant con su id (botón para copiarlo), su
  entidad, sus dominios y cuántas `TenantFeature` tiene encendidas; usa los
  permisos de entidades. Su tarjeta cambia sus funcionalidades y lleva a la
  entidad y al ejecutor de comandos (`?tenant=<id>`).
- Sistema → Funcionalidades (permisos `tenant-features.view` y
  `tenant-features.update`) es la matriz tenant × funcionalidad: los cambios
  se marcan y se guardan juntos con la contraseña del usuario. Las
  funcionalidades en `FEATURES_FORCE_OFF` quedan bloqueadas.
- Todo cambio, desde Admin o con `tenants:feature`, pasa por
  `App\Services\TenantFeatureSwitcher`: al encender `tenant-settings`
  primero corre `tenants:copy-settings` (si falla, queda apagada) y cada
  cambio queda en la auditoría del tenant con quién lo hizo.

#### Ejecutor de comandos

Ejecuta comandos artisan y scripts PHP en el servidor desde el navegador, sin
entrar al VPS ni usar `docker exec`.

- Siempre activo para los administradores. `ADMIN_COMMAND_RUNNER_USERS`
  (usuarios separados por comas) lo limita a algunos; para los demás sus
  rutas responden 404 y el menú lo oculta. La configuración está en
  `config/admin.php`.
- Cada ejecución pide la contraseña del usuario y queda guardada, con quién la
  hizo, qué ejecutó, su código de salida y su salida (cortada en 1 MB), en la
  tabla central `admin_command_runs`, que es su registro de auditoría.
- Las ejecuciones pasan por la cola (`RunAdminCommand`, sin reintentos) y
  corren en un proceso PHP aparte con un límite de tiempo
  (`ADMIN_COMMAND_RUNNER_TIMEOUT`, 900 segundos por defecto); hace falta un
  worker de cola.
- Un comando artisan corre como `php artisan <comando> <argumentos>
  --no-interaction`, sin shell. Los comandos interactivos o sin fin
  (`tinker`, `serve`, `queue:work`, ...) no se ofrecen.
- Un script de comandos (la opción por defecto) tiene un comando artisan por
  línea y corre en una sola ejecución, en orden, hasta el primero que falle.
  Su editor (CodeMirror 6, cargado solo en esa página) colorea, sugiere
  comandos, opciones, ids de tenant, funcionalidades y slugs de entidad,
  muestra la ayuda al pasar el cursor y marca los comandos desconocidos con
  "¿Quiso decir …?"; el panel lateral inserta ids, slugs, funcionalidades y
  plantillas donde está el cursor. La página de la ejecución separa la
  salida por línea (OK, Falló, Omitido).
- Un script PHP se pasa por la entrada estándar a `php`, que arranca la
  aplicación y, si se eligió un tenant, lo inicializa.
- No hay shell, por decisión (2026-12-21). Quien entre a Admin con el
  ejecutor encendido puede correr cualquier PHP, así que conviene dejarlo
  apagado donde no haga falta.

Admin **no debe** depender del estado de la base de datos tenant salvo que una
feature realice diagnósticos o mantenimiento explícito entre tenants.

### Office

El portal Office (funcionarios) es para los paneles de funcionarios del
municipio y sus flujos operativos.

| Aspecto | Valor |
|---|---|
| Namespace | `App\Office` |
| Rutas | `routes/office` |
| Grupo de middleware | `office.web` / `office.api` |
| Guard de auth | `office` |
| Middleware de tenancy | habilitado |
| Vista raíz de Inertia | `resources/views/office.blade.php` |
| Entry de frontend | `resources/js/office.ts` |
| Árbol de frontend | `resources/js/office` |

Responsabilidades actuales:

- flujos del funcionario de tesorería;
- búsqueda y detalle de predios para funcionarios;
- liquidación, facturas y estados de cuenta del impuesto predial;
- generación masiva de facturas y estados de cuenta;
- configuración de tesorería;
- jobs de fondo bajo contexto tenant;
- importación de nóminas de Recursos Humanos, mientras ese módulo siga activo;
- un subárbol de API JSON para el Financiero Bridge (ver abajo) — este es el
  único lugar donde Office sirve intencionalmente una API servidor-a-servidor
  que no es Inertia, en lugar de páginas para el funcionario.

#### Financiero Bridge

financiero (el predecesor legacy de esta app, que sigue corriendo en paralelo
bajo `financiero` para los dominios aún no migrados a AMS 0.2)
se integra con AMS mediante HTTP autenticado, no acceso directo a base de
datos. Esto vive enteramente dentro de Office:

- el guard `financiero_service` (`config/auth.php`), respaldado por
  `App\Models\FinancieroServicePrincipal` del esquema central (tokens de
  Sanctum con abilities delimitadas);
- controladores bajo
  `app/Office/Http/Controllers/Api/Financiero/{Content,PropertyTax,HumanResources}/`,
  enrutados bajo `/office/api/financiero/*` en `routes/office/api.php`;
- una excepción de embed-login: `GET /office/embed/login` queda fuera de
  `auth:office` (porque es la ruta que establece la sesión) pero sigue dentro
  del grupo de rutas `office` y del middleware `tenancy`.

Ver `../gaps.md` §6 para el inventario completo de rutas/controladores y el
trabajo de migración restante (varios puntos de código legacy todavía usan
`Tenant::legacyDatabase()` directamente en lugar del bridge).

El código Office puede asumir que un tenant está inicializado cuando corre bajo
rutas Office. No debe asumir que existe un AdminUser.

### Counter

El portal Counter (ciudadanía) es para las páginas de atención al ciudadano de
cada municipio.

| Aspecto | Valor |
|---|---|
| Namespace | `App\Counter` |
| Rutas | `routes/counter` |
| Grupo de middleware | `counter.web` |
| Guard de auth | `counter` |
| Middleware de tenancy | habilitado |
| Vista raíz de Inertia | `resources/views/counter.blade.php`, o `counter-tailwind.blade.php` con `counter-restyle` activo |
| Entry de frontend | `resources/js/counter.ts` (Bootstrap) o `resources/js/counter-tailwind.ts` (Tailwind IDEAL.10) |
| Árbol de frontend | `resources/js/counter` (el diseño Tailwind en `resources/js/counter/tailwind`) |

Responsabilidades actuales:

- página de inicio pública del municipio;
- registro e inicio de sesión ciudadano;
- búsqueda pública de predios;
- detalle público del predio;
- descarga de facturas y estados de cuenta por el ciudadano;
- páginas de resultado de pago electrónico.

El código Counter debe ser más estricto sobre la exposición de datos que Office.
Las respuestas de Counter no deben exponer IDs internos, estado solo-de-staff,
credenciales, ni datos sensibles del propietario.

### Shared

Shared es para código de frontend reutilizable entre portales.

Ruta: `resources/js/shared`.

Contenido adecuado:

- componentes genéricos de tabla y paginación;
- renderizado de alertas y mensajes flash;
- utilidades de formato (números, fechas);
- tipos comunes (timestamps, paginación, soft deletes, tenants/dominios);
- plugins de helpers de rutas/acciones independientes del portal.

No poner componentes de negocio específicos de un portal en shared. Un
componente no es compartido solo porque dos páginas usen marcado similar.

## Registro de Rutas

Las rutas se registran en `bootstrap/app.php`.

**Rutas Admin:**
- registradas para cada dominio central de `config('tenancy.central_domains')`;
- usan middleware `admin.web`;
- prefijo de nombre de ruta `admin.`;
- viven bajo `routes/admin`.

**Rutas Office:**
- usan `office.web` para web y `office.api` para APIs;
- son tenant-aware mediante el grupo de middleware `tenancy`;
- prefijo de URL `office` (APIs bajo `office/api`);
- prefijo de nombre de ruta `office.`;
- viven bajo `routes/office`;
- alias legacy de la API: el agente de eCollect y las confirmaciones de pago de
  eCollect y Wompi siguen respondiendo en `/private/api/v1/...` (nombres de
  ruta `office.api.legacy.v1.*`).

**Rutas Counter:**
- usan `counter.web`;
- son tenant-aware mediante el grupo de middleware `tenancy`;
- sin prefijo de URL (raíz del dominio tenant);
- prefijo de nombre de ruta `counter.`;
- viven bajo `routes/counter`.

**Interruptores de portal:** cada tenant se asocia a un registro de la tabla
central `entities` (`Tenant::entityRecord()`), con `is_active`,
`is_office_enabled` e `is_counter_enabled`. El middleware
`EnsurePortalIsEnabled` (enum `App\Enums\Portal`) responde 404 en las rutas
web de Office o Counter cuando la entidad está inactiva, no tiene tenant o el
portal está apagado. Las APIs no pasan por este control.

No agregar nuevas rutas a archivos de rutas 0.1 eliminados (`routes/web.php`,
`routes/tenant.php`, `routes/public.php`, `routes/financiero/*`).

## Grupos de Middleware

Declarados en `bootstrap/app.php`.

| Grupo | Comportamiento |
|---|---|
| `tenancy` | Impide acceso desde dominios centrales e inicializa tenancy por subdominio |
| `admin.web` | Web + manejo de Inertia Admin |
| `office.web` | Web + tenancy + protección de mantenimiento + `EnsurePortalIsEnabled:office` + Inertia Office |
| `counter.web` | Web + tenancy + protección de mantenimiento + `EnsurePortalIsEnabled:counter` + `RedactPiiOnCounterRoutes` + Inertia Counter |
| `office.api` / `counter.api` | API + tenancy + protección de mantenimiento |

Admin no usa el grupo de middleware tenant por defecto.

## Inertia: Vistas Raíz y Props Compartidas

Admin y los portales extienden `App\Http\Middleware\HandleInertiaRequestsBase`.

**Props compartidas base:**

- mensajes flash: `flash.error`, `flash.warning`, `flash.success`, `flash.info`;
- `tenant`: datos del tenant si está inicializado.

Las claves flash están **prefijadas por portal** para evitar que mensajes de un
portal aparezcan en otro a través de la sesión compartida:

- Admin: `admin.` → `session()->flash('admin.success', '...')`
- Office: `office.` → `session()->flash('office.success', '...')`
- Counter: `counter.` → `session()->flash('counter.success', '...')`

`raw_error` ha sido eliminado de las props compartidas.

**Adiciones por portal:**

- Admin comparte `auth.user` del guard `admin`.
- Office comparte `auth.user` del guard `office`, `auth.permissions` (permisos
  del catálogo que tiene el usuario, solo para ocultar controles), `navigation`
  (los módulos que el usuario puede abrir y la barra del módulo actual, construidos
  en el servidor), `navigationIndex` (todos los enlaces alcanzables, enviado una
  vez, para la búsqueda de atajos) e `isEmbedded`.
- Counter comparte `auth.user` del guard `counter`.

## Entrypoints de Frontend

Entradas de Vite:

```
resources/css/admin.css    resources/js/admin.ts
resources/css/office-tailwind.css   resources/js/office.ts
resources/css/counter.scss  resources/js/counter.ts
```

El alias `@` apunta a `resources/js`.

Patrones de importación válidos:

```ts
// Admin importando su layout
import Layout from '@/admin/layouts/AdminLayout.vue';

// Office importando tabla compartida
import Table from '@/shared/components/Table.vue';

// Counter importando su layout
import Layout from '@/counter/layouts/Default.vue';
```

No importar `@/office/*` desde Counter o Admin, ni `@/counter/*` desde Office
o Admin. Usar `@/shared/*` para código estable entre portales.

## Navegación de Frontend

Usar **Laravel Wayfinder** para toda la navegación del frontend. Importar las
funciones generadas desde `@/actions/` (controladores) o `@/routes/` (rutas
con nombre). No construir URLs como strings ni usar el helper `route()` de
Ziggy en páginas Vue nuevas. Pasar los objetos de acción de Wayfinder
directamente a `<Link href="...">` y `<Form action="...">` sin extraer `.url`.

## Capas del Backend

Al agregar o migrar features, usar esta jerarquía:

1. **Rutas** — definen la forma pública y los nombres de ruta.
2. **Controladores** — manejan el flujo de request: autorización, delegación de validación, composición de respuesta.
3. **Form Requests** — validan entrada para escrituras no triviales.
4. **Modelos** — representan el estado de dominio persistido y sus relaciones.
5. **Servicios** — ejecutan flujos de trabajo, cálculos, integraciones y orquestación de persistencia.
6. **Jobs** — ejecutan trabajo largo o en cola.
7. **Policies** — protegen acciones sobre modelos.
8. **Páginas Inertia** — renderizan la UI.

No poner reglas de cálculo en páginas Vue. No poner flujos de base de datos
pesados en Vue. No hacer que los controladores sean el único lugar donde un
proceso de negocio pueda reutilizarse o probarse.

## Malos Olores Arquitecturales Actuales

Existen porque el refactor está incompleto. No copiarlos en código nuevo:

- métodos de controlador que retornan `back()` como placeholders;
- bloques de rutas legacy comentados;
- archivos vacíos usados como placeholders;
- directorios `pages_` de páginas legacy;
- nombres de clase en español para comportamiento nuevo;
- referencias a controladores o helpers 0.1 eliminados;
- lógica de negocio oculta dentro de páginas Vue;
- páginas de Counter recibiendo payloads completos de modelos de Office sin transformación.

Al migrar, eliminar el mal olor en el área objetivo en lugar de normalizarlo.

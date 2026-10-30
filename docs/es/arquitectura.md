# Arquitectura

AMS 0.2 está organizado en torno a subapps y tenancy. El objetivo arquitectural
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

## Límites de las Subapps

### Admin

Admin es para administradores de la plataforma y operaciones centrales.

| Aspecto | Valor |
|---|---|
| Namespace | `App\Admin` |
| Rutas | `routes/admin` |
| Grupo de middleware | `admin.web` |
| Guard de auth | `admin` |
| Vista raíz de Inertia | `resources/views/admin.blade.php` |
| Entry de frontend | `resources/js/admin.ts` |
| Árbol de frontend | `resources/js/admin` |

Responsabilidades actuales:

- página de bienvenida central;
- autenticación de administrador;
- shell del dashboard;
- CRUD de tenants y dominios;
- usuarios administradores centrales.

Admin **no debe** depender del estado de la base de datos tenant salvo que una
feature realice diagnósticos o mantenimiento explícito entre tenants.

### Private

Private es para los paneles de funcionarios del municipio y sus flujos operativos.

| Aspecto | Valor |
|---|---|
| Namespace | `App\Private` |
| Rutas | `routes/private` |
| Grupo de middleware | `private.web` / `private.api` |
| Guard de auth | `private` |
| Middleware de tenancy | habilitado |
| Vista raíz de Inertia | `resources/views/private.blade.php` |
| Entry de frontend | `resources/js/private.ts` |
| Árbol de frontend | `resources/js/private` |

Responsabilidades actuales:

- flujos del funcionario de tesorería;
- búsqueda y detalle de predios para funcionarios;
- liquidación, facturas y estados de cuenta del impuesto predial;
- generación masiva de facturas y estados de cuenta;
- configuración de tesorería;
- jobs de fondo bajo contexto tenant;
- importación de nóminas de Recursos Humanos, mientras ese módulo siga activo;
- un subárbol de API JSON para el Financiero Bridge (ver abajo) — este es el
  único lugar donde Private sirve intencionalmente una API servidor-a-servidor
  que no es Inertia, en lugar de páginas para el funcionario.

#### Financiero Bridge

financiero (el predecesor legacy de esta app, que sigue corriendo en paralelo
bajo `financiero` para los dominios aún no migrados a AMS 0.2)
se integra con AMS mediante HTTP autenticado, no acceso directo a base de
datos. Esto vive enteramente dentro de Private:

- el guard `financiero_service` (`config/auth.php`), respaldado por
  `App\Models\FinancieroServicePrincipal` del esquema central (tokens de
  Sanctum con abilities delimitadas);
- controladores bajo
  `app/Private/Http/Controllers/Api/Financiero/{PropertyTax,HumanResources}/`,
  enrutados bajo `/private/api/financiero/*` en `routes/private/api.php`;
- una excepción de embed-login: `GET /private/embed/login` queda fuera de
  `auth:private` (porque es la ruta que establece la sesión) pero sigue dentro
  del grupo de rutas `private` y del middleware `tenancy`.

Ver `../gaps.md` §6 para el inventario completo de rutas/controladores y el
trabajo de migración restante (varios puntos de código legacy todavía usan
`Tenant::legacyDatabase()` directamente en lugar del bridge).

El código Private puede asumir que un tenant está inicializado cuando corre bajo
rutas Private. No debe asumir que existe un AdminUser.

### Public

Public es para las páginas citizen-facing de cada municipio.

| Aspecto | Valor |
|---|---|
| Namespace | `App\Public` |
| Rutas | `routes/public` |
| Grupo de middleware | `public.web` |
| Guard de auth | `public` |
| Middleware de tenancy | habilitado |
| Vista raíz de Inertia | `resources/views/public.blade.php` |
| Entry de frontend | `resources/js/public.ts` |
| Árbol de frontend | `resources/js/public` |

Responsabilidades actuales:

- página de inicio pública del municipio;
- registro e inicio de sesión ciudadano;
- búsqueda pública de predios;
- detalle público del predio;
- descarga de facturas y estados de cuenta por el ciudadano;
- páginas de resultado de pago electrónico.

El código Public debe ser más estricto sobre la exposición de datos que Private.
Las respuestas públicas no deben exponer IDs internos, estado solo-de-staff,
credenciales, ni datos sensibles del propietario.

### Shared

Shared es para código de frontend reutilizable entre subapps.

Ruta: `resources/js/shared`.

Contenido adecuado:

- componentes genéricos de tabla y paginación;
- renderizado de alertas y mensajes flash;
- utilidades de formato (números, fechas);
- tipos comunes (timestamps, paginación, soft deletes, tenants/dominios);
- plugins de helpers de rutas/acciones subapp-agnósticos.

No poner componentes de negocio específicos de una subapp en shared. Un
componente no es compartido solo porque dos páginas usen marcado similar.

## Registro de Rutas

Las rutas se registran en `bootstrap/app.php`.

**Rutas Admin:**
- registradas para cada dominio central de `config('tenancy.central_domains')`;
- usan middleware `admin.web`;
- prefijo de nombre de ruta `admin.`;
- viven bajo `routes/admin`.

**Rutas Private:**
- usan `private.web` para web y `private.api` para APIs;
- son tenant-aware mediante el grupo de middleware `tenancy`;
- prefijo de URL `private`;
- prefijo de nombre de ruta `private.`;
- viven bajo `routes/private`.

**Rutas Public:**
- usan `public.web`;
- son tenant-aware mediante el grupo de middleware `tenancy`;
- sin prefijo de URL `public` (raíz del dominio tenant);
- prefijo de nombre de ruta `public.`;
- viven bajo `routes/public`.

No agregar nuevas rutas a archivos de rutas 0.1 eliminados (`routes/web.php`,
`routes/tenant.php`, `routes/public.php`, `routes/financiero/*`).

## Grupos de Middleware

Declarados en `bootstrap/app.php`.

| Grupo | Comportamiento |
|---|---|
| `tenancy` | Impide acceso desde dominios centrales e inicializa tenancy por subdominio |
| `admin.web` | Web + manejo de Inertia Admin |
| `private.web` | Web + tenancy + protección de mantenimiento + Inertia Private |
| `public.web` | Web + tenancy + protección de mantenimiento + Inertia Public |
| `private.api` / `public.api` | API + tenancy |

Admin no usa el grupo de middleware tenant por defecto.

## Inertia: Vistas Raíz y Props Compartidas

Todas las subapps extienden `App\Http\Middleware\HandleInertiaRequestsBase`.

**Props compartidas base:**

- mensajes flash: `flash.error`, `flash.warning`, `flash.success`, `flash.info`;
- `tenant`: datos del tenant si está inicializado.

Las claves flash están **prefijadas por subapp** para evitar que mensajes de una
subapp aparezcan en otra a través de la sesión compartida:

- Admin: `admin.` → `session()->flash('admin.success', '...')`
- Private: `private.` → `session()->flash('private.success', '...')`
- Public: `public.` → `session()->flash('public.success', '...')`

`raw_error` ha sido eliminado de las props compartidas.

**Adiciones por subapp:**

- Admin comparte `auth.user` del guard `admin`.
- Private comparte `auth.user` del guard `private`, `auth.permissions` (permisos
  del catálogo que tiene el usuario, solo para ocultar controles), `navigation`
  (los módulos que el usuario puede abrir y la barra del módulo actual, construidos
  en el servidor), `navigationIndex` (todos los enlaces alcanzables, enviado una
  vez, para la búsqueda de atajos) e `isEmbedded`.
- Public comparte `auth.user` del guard `public`.

## Entrypoints de Frontend

Entradas de Vite:

```
resources/css/admin.scss    resources/js/admin.ts
resources/css/private.scss  resources/js/private.ts
resources/css/public.scss   resources/js/public.ts
```

El alias `@` apunta a `resources/js`.

Patrones de importación válidos:

```ts
// Admin importando su layout
import Layout from '@/admin/layouts/Default.vue';

// Private importando tabla compartida
import Table from '@/shared/components/Table.vue';

// Public importando su layout
import Layout from '@/public/layouts/Default.vue';
```

No importar `@/private/*` desde Public o Admin, ni `@/public/*` desde Private
o Admin. Usar `@/shared/*` para código estable entre subapps.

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
- páginas públicas recibiendo payloads completos de modelos privados sin transformación.

Al migrar, eliminar el mal olor en el área objetivo en lugar de normalizarlo.

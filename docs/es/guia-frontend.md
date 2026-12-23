# Guía de Frontend

El código frontend de AMS es Vue 3 con Inertia, Vite, Bootstrap 5, Bootstrap
Icons, TypeScript y plugins auxiliares compartidos.

La refactorización de frontend 0.2 separa el código de Admin, del portal Office
(funcionarios), del portal Counter (ciudadanía) y de Shared. No agregar páginas nuevas al árbol antiguo 0.1 `resources/js/Pages`.

## Entrypoints

Vite construye bundles separados:

- Admin: `resources/js/admin.ts` y `resources/css/admin.css` (Tailwind);
- Office: `resources/js/office.ts` y `resources/css/office-tailwind.css` (Tailwind y el stylebook);
- Counter: `resources/js/counter.ts` y `resources/css/counter.scss`
  (Bootstrap), o `resources/js/counter-tailwind.ts` y
  `resources/css/counter-tailwind.css` (Tailwind) para los tenants con
  `counter-restyle` activo;
- Sitio IDEAL.10: `resources/js/site.ts` y `resources/css/site.css`
  (Tailwind, con SSR), solo en los dominios de `APP_SITE_DOMAINS`;
- Bienvenida de AMS: `resources/js/welcome.ts` y `resources/css/welcome.scss`,
  en `/` de los dominios de Admin mientras el sitio no está activo.

Cada entry se monta a través de una raíz Blade separada:

- `resources/views/admin.blade.php`;
- `resources/views/office.blade.php`;
- `resources/views/counter.blade.php`.

Esta separación es intencional. No hacer que una página Counter dependa del
entrypoint o del estado global de Office.

## Reglas de Carpetas

Usar estas rutas:

| Aspecto | Ruta |
| --- | --- |
| Páginas Admin | `resources/js/admin/pages` |
| Layout Admin | `resources/js/admin/layouts` |
| Composables Admin | `resources/js/admin/composables` |
| Tipos Admin | `resources/js/admin/types` |
| Páginas Office | `resources/js/office/pages` |
| Layout Office | `resources/js/office/layouts` |
| Componentes Office | `resources/js/office/components` |
| Composables Office | `resources/js/office/composables` |
| Tipos Office | `resources/js/office/types` |
| Páginas Counter | `resources/js/counter/pages` |
| Layout Counter | `resources/js/counter/layouts` |
| Componentes Counter | `resources/js/counter/components` |
| Composables Counter | `resources/js/counter/composables` |
| Tipos Counter | `resources/js/counter/types` |
| Componentes Shared | `resources/js/shared/components` |
| Composables Shared | `resources/js/shared/composables` |
| Tipos Shared | `resources/js/shared/types` |
| Plugins/utilidades Shared | `resources/js/shared` |

Los directorios llamados `pages_` o `components_` son áreas de retención de la
migración. No agregar trabajo 0.2 nuevo allí.

## Imports

El alias `@` apunta a `resources/js`.

Patrones de importación permitidos:

```ts
import Layout from '@/office/layouts/Default.vue';
import Table from '@/shared/components/Table.vue';
import type { Property } from '@/office/types/treasury/Property';
```

Evitar:

```ts
import Something from '@/office/...';  // inside Counter or Admin
import Something from '@/counter/...'; // inside Office or Admin
```

Mover el código realmente reutilizable a `shared`. Mantener el código
específico de cada portal dentro del portal propietario.

## Páginas

Las páginas Inertia deben mapear claramente a las respuestas del controlador
backend.

Usar los nombres de página estándar:

- `Index.vue`;
- `Show.vue`;
- `Create.vue`;
- `Edit.vue`.

Mantener las carpetas de páginas alineadas con la estructura de rutas/recursos.

Ejemplos:

- `resources/js/office/pages/treasury/properties/Index.vue`;
- `resources/js/office/pages/treasury/assessments/Show.vue`;
- `resources/js/office/pages/treasury/settings/interest-rates/Create.vue`;
- `resources/js/counter/pages/property-tax/Index.vue`.

Las páginas pueden componer formularios, tablas, filtros y acciones. No deben
contener cálculos de negocio que también deban ser correctos en el servidor.

## Layouts

Admin y cada portal tienen un layout por defecto propio:

- Admin: `resources/js/admin/layouts/AdminLayout.vue`;
- Office: `resources/js/office/layouts/Default.vue`;
- Counter: `resources/js/counter/layouts/Default.vue`.

Usar el layout correcto para cada portal. No importar el layout de Office
dentro de Counter o Admin.

El layout de Office tiene soporte de modo embebido a través de
`useIsEmbedded()`. Preservar esto al construir pantallas que puedan cargarse
dentro de otro frame o sistema anfitrión.

La navegación de Office se construye en el servidor, una barra por módulo
(`App\Office\Navigation\OfficeNavigation::modules()`: Tesorería, Recursos
humanos, Administración). Cada `NavigationModule` tiene una ruta de inicio, los
prefijos de nombres de ruta que le pertenecen y sus ítems. `NavigationBuilder` la
filtra para el usuario y comparte `navigation` como `{module, modules, items}`: el
módulo de la ruta actual (`null` en el tablero), los módulos que el usuario puede
abrir y la barra del módulo actual. Los módulos de `App\Enums\OfficeModule`
(Tesorería, Recursos humanos) son features de Pennant por entidad: si la entidad
los tiene apagados, se ocultan de la navegación. También comparte `navigationIndex` (prop
*once* con todos los enlaces alcanzables) para la búsqueda de atajos. Nunca
escribir ítems de menú a mano en Vue.

- **Agregar un enlace:** agregar un `NavigationItem` a su módulo, una etiqueta en
  `navigation.*` de `lang/es_CO/office.php` y mapear su ruta en
  `RoutePermissionMap`. Las pantallas que generan documentos van en un grupo
  (`Documentos`, `Actos administrativos`, `Procesos`, `Parametrización`), no en el
  primer nivel.
- **Agregar un módulo:** agregar un `NavigationModule` con su ruta de inicio
  (renderizada por `ModuleIndexController` como `pages/modules/Index.vue`),
  listar esa ruta en `RoutePermissionMap::MODULE_INDEX_ROUTES` y agregar la
  etiqueta y descripción `modules.{key}`. El inicio de un módulo no tiene permiso
  propio: abre para quien alcance alguno de sus enlaces, y un módulo sin enlaces
  alcanzables se oculta en todas partes.
- **Pendientes:** los contadores del tablero y de los inicios de módulo están en
  `App\Office\Navigation\PendingWork`; un contador solo se calcula si el
  usuario puede abrir la página a la que enlaza, y si falla muestra "—" sin romper
  la página.
- **Desbordamiento:** la barra nunca se parte ni ensancha la página.
  `useNavOverflow` mide los ítems y pasa los que no caben a un menú "Más" al final
  (los grupos quedan como encabezados); por debajo de 768px todo va a un único
  menú. La barra además recorta con CSS hasta que se mide, y sus menús usan la
  estrategia *fixed* de Popper para no quedar recortados.
- **Embebido:** dentro de Financiero la barra es compacta (`priv-navbar--compact`):
  sin marca, área de usuario ni selector de módulo; "Inicio" envía
  `goToModuleIndex` a Financiero y los resultados de búsqueda de otro módulo se
  abren en una pestaña nueva.
- `office.root` es el tablero (módulos, pendientes, actividad reciente y búsqueda
  de atajos) y la página de llegada tras iniciar sesión.

## Componentes Shared

Los componentes Shared deben tener contratos neutrales.

Los componentes shared actualmente útiles incluyen:

- `ActionButtons.vue`;
- `Alert.vue`;
- `Alerts.vue`;
- `Copyright.vue`;
- `Filters.vue`;
- `FlashMessages.vue`;
- `Modal.vue` — contenedor genérico de confirmación/diálogo, ver
  [Confirmando Acciones Destructivas](#confirmando-acciones-destructivas);
- `Table.vue`;
- `TimeElapsed.vue`;
- componentes de paginador.

Al agregar algo a shared, preguntar:

1. ¿Pueden Admin, Office y Counter usar esto sin importar tipos de un
   portal?
2. ¿Es el componente lo suficientemente genérico como para mantenerse
   estable?
3. ¿Evita dependencias ocultas de un prefijo de ruta o modelo de dominio
   específico?

Si no, mantenerlo en el portal.

## Tipos

Usar tipos TypeScript para reflejar los payloads del backend.

Tipos de modelo Shared:

- `resources/js/shared/types/models/Tenant.ts`;
- `resources/js/shared/types/models/Domain.ts`;
- paginación, timestamps, soft deletes, credenciales de base de datos,
  procesadores de pago.

Tipos de Treasury en Office:

- `Property.ts`;
- `PropertyRecord.ts`;
- `PropertyOwner.ts`;
- `PropertyTaxAssessment.ts`;
- tipos de configuración.

Tipos Counter:

- `CounterPageProps.ts`;
- `CounterProperty.ts`;
- `models/CounterUser.ts` (usuario ciudadano).

No importar tipos de Office en páginas Counter si el payload de Counter está
censurado o es estructuralmente distinto. Crear un tipo Counter.

## Rutas Desde Vue

El proyecto usa helpers de ruta al estilo Ziggy/Wayfinder.

Reglas:

- los nombres de ruta en Vue deben coincidir con el registro de rutas del
  backend;
- no codificar URLs de forma fija si existe una ruta con nombre;
- actualizar los prefijos de ruta al migrar controladores/rutas;
- vigilar los nombres de ruta transicionales `org.*` y evitar propagarlos
  hacia nuevas áreas aisladas.

Ejemplo:

```ts
router.get(route(routePrefix + '.show', property.id));
```

Esto es aceptable cuando el archivo define `routePrefix` cerca de la parte
superior.

## Filtros y Recargas

Las páginas actuales suelen usar objetos de filtro reactivos y
`router.reload`.

Mantener este patrón para el filtrado simple de índices:

```ts
const filters = ref({
    search: route().queryParams.search || null,
});

watch(filters, (filters) => {
    router.reload({ data: { ...filters, page: null } });
}, { deep: true });
```

Para filtros más complejos, considerar un componente `Filters` compartido o
una función de composición local, pero no sobre-abstraer una única página.

## Formularios y Acciones

Usar formularios Inertia o los patrones locales existentes para pantallas de
escritura.

Reglas:

- mantener la validación en el backend;
- mostrar los mensajes flash del backend a través de los componentes
  compartidos de alerta/flash;
- evitar duplicar manualmente las etiquetas de enum del backend cuando el
  backend puede proveer mapas;
- deshabilitar o indicar acciones de larga duración cuando corresponda;
- mantener los nombres de ruta centralizados en una constante `routePrefix`.

### Fechas

`shared/components/date-picker/DateField.vue` es una fecha escrita como
`dd/mm/aaaa` en cualquier navegador, con el aspecto del calendario de Financiero.
Su modelo es `YYYY-MM-DD`, o vacío mientras no haya una fecha completa. `min` y
`max` bloquean los días por fuera; el servidor igual valida. Las cuentas de
fechas están en `shared/dates/calendar.ts` y las prueba
`tests/Visual/calendar-dates.spec.ts`.

```vue
<DateField id="due" v-model="form.due_on" :min="today"></DateField>
```

Lo usan las pantallas de gestión documental; las demás siguen con el campo del
navegador.

### Confirmando Acciones Destructivas

Nunca construir una UI de confirmación específica de página (intercambio de
botones inline, estado show/hide personalizado, `window.confirm`). Todo
diálogo de confirmación debe renderizarse a través de
`resources/js/shared/components/Modal.vue`, que es un par
`.modal`/`.modal-backdrop` de Bootstrap plano controlado por estado de Vue
(sin dependencia de Bootstrap JS), de modo que siempre coincida con el
estilo de modal de la aplicación.

Para una acción destructiva sobre una fila o recurso individual, reutilizar
`resources/js/office/components/actions/ConfirmAction.vue` — ya combina
`ActionButton` + `Modal`. No escribir un nuevo componente de confirmación
inline para una página nueva; extender `ConfirmAction` si le falta alguna
opción.

`resources/js/shared/components/ActionButtons.vue` (la barra de acciones
superior) tiene soporte de primera clase para acciones comunes:
`enableCreate`, `enableSubmit`, `enableSearch`, `enablePdfExport`,
`enableExcelExport`, y `enableDelete` (confirma a través de `Modal`
internamente, luego emite `delete`). Si una página necesita una de estas,
usar el prop/emit — no colocar un botón con estilo distinto dentro del
`<slot>` genérico. Ese slot existe solo para controles que son realmente
puntuales y no vale la pena generalizar; un botón `.btn-action` colocado
ahí en vez de un prop de primera clase se verá visualmente inconsistente
con el resto de la barra. Si un nuevo botón de la barra de acciones será
necesario en más de una página, agregarlo a `ActionButtons` como un nuevo
par prop/emit (siguiendo el estilo de ícono SVG `.btn-action`), no como uso
de slot.

## Estilos

Bootstrap 5 es la base actual. Bootstrap Icons está disponible.

Usar archivos de entrada SCSS por portal:

- `counter.scss`;
- estilos compartidos importados donde corresponda.

Office no usa Bootstrap: es Tailwind 4 con el stylebook de Ideal 10
(`@ideal10/stylebook`, ver `docs/frontend-guide.md`). El sitio y el
Admin nuevo usan Tailwind 4 con el diseño IDEAL.10; Counter se convierte aparte
(fase 6 de la fusión con ideal-10.com, ver
`docs/frontend-guide.md`).

### Counter con Tailwind (`counter-restyle`)

El Counter tiene dos diseños completos, elegidos en cada request por la
funcionalidad de tenant `counter-restyle` (apagada por defecto;
`php artisan tenants:feature counter-restyle --tenant=<id> --on`):

- apagada: `counter.blade.php`, `counter.ts`, `counter.scss` y las páginas
  Bootstrap de `resources/js/counter/{pages,components,layouts}`, como antes;
- encendida: `counter-tailwind.blade.php`, `counter-tailwind.ts`,
  `counter-tailwind.css` y las páginas IDEAL.10 de
  `resources/js/counter/tailwind/{pages,components,layouts}`.

El middleware Inertia del Counter elige la vista raíz y agrega `-restyle` a la
versión de assets, así que cambiar la funcionalidad recarga las páginas
abiertas. Los controladores renderizan los mismos nombres de página en ambos
casos: **una página Counter nueva o modificada necesita las dos versiones**
(`tests/Counter/Unit/CounterRestylePagesTest` lo verifica). Las utilidades
llevan el prefijo `tw:`; la entrada incluye preflight y unas
pocas clases `ct-*` (tarjetas, botones, campos, tablas). Los íconos siguen con
Bootstrap Icons. Cuando todos los tenants la tengan encendida, borrar el
diseño Bootstrap y la funcionalidad.

## Disciplina de Datos Públicos

Las páginas Counter deben diseñarse en torno a payloads seguros.

No asumir que un modelo de Office serializado a JSON es seguro para Counter. Los
tipos y páginas Counter deben recibir solo los campos que los usuarios tienen
permitido ver.

Ejemplos de áreas sensibles:

- números de identificación del propietario;
- nombres del propietario;
- credenciales de pago del tenant;
- estado interno de transacciones;
- registros eliminados/soft-deleted;
- campos de tenant exclusivos de admin.

## Migrando una Página de Frontend

1. Localizar la página antigua en `main` o en `pages_`.
2. Identificar el portal propietario (o Admin).
3. Crear la página bajo el árbol `pages` correcto.
4. Reemplazar los imports de layout antiguos.
5. Reemplazar los imports de componentes antiguos con imports de
   portal/shared.
6. Crear o actualizar los tipos TypeScript.
7. Actualizar la ruta `Inertia::render()` del controlador.
8. Actualizar los nombres de ruta usados en Vue.
9. Eliminar la página antigua solo cuando ninguna ruta/controlador la
   referencie.
10. Ejecutar `npm run build` o la verificación de frontend correspondiente.

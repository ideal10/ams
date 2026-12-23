# Frontend Guide

AMS frontend code is Vue 3 with Inertia, Vite, Bootstrap 5, Bootstrap Icons,
TypeScript, and shared helper plugins.

The 0.2 frontend refactor separates Admin, the Office and Counter portals, and Shared
code.
Do not add new pages to the old 0.1 `resources/js/Pages` tree.

## Entrypoints

Vite builds separate bundles:

- Admin: `resources/js/admin.ts` and `resources/css/admin.css` (Tailwind);
- Office: `resources/js/office.ts` and `resources/css/office-tailwind.css` (Tailwind and the stylebook);
- Counter: `resources/js/counter.ts` and `resources/css/counter.scss`.

Each entry mounts through a separate Blade root:

- `resources/views/admin.blade.php`;
- `resources/views/office.blade.php`;
- `resources/views/counter.blade.php`.

This separation is intentional. Do not make a Counter page rely on Office's
entrypoint or global state.

## Folder Rules

Use these paths:

| Concern | Path |
| --- | --- |
| Admin pages | `resources/js/admin/pages` |
| Admin layouts | `resources/js/admin/layouts` (`AdminLayout`, `GuestLayout`) |
| Admin components | `resources/js/admin/components` |
| Admin helpers (`i18n`, `can`, `send`) | `resources/js/admin/lib` |
| Admin composables | `resources/js/admin/composables` |
| Admin types | `resources/js/admin/types` |
| Office pages | `resources/js/office/pages` |
| Office layout | `resources/js/office/layouts` |
| Office components | `resources/js/office/components` |
| Office composables | `resources/js/office/composables` |
| Office types | `resources/js/office/types` |
| Counter pages | `resources/js/counter/pages` |
| Counter layout | `resources/js/counter/layouts` |
| Counter components | `resources/js/counter/components` |
| Counter composables | `resources/js/counter/composables` |
| Counter types | `resources/js/counter/types` |
| Shared components | `resources/js/shared/components` |
| Shared composables | `resources/js/shared/composables` |
| Shared types | `resources/js/shared/types` |
| Shared plugins/utilities | `resources/js/shared` |

Directories named `pages_` or `components_` are migration holding areas. Do not
add new 0.2 work there.

## Imports

The `@` alias points to `resources/js`.

Allowed import patterns:

```ts
import Layout from '@/office/layouts/Default.vue';
import Table from '@/shared/components/Table.vue';
import type { Property } from '@/office/types/treasury/Property';
```

Avoid:

```ts
import Something from '@/office/...';  // inside Counter or Admin
import Something from '@/counter/...'; // inside Office or Admin
```

Move truly reusable code to `shared`. Keep Admin- or portal-specific code inside
its owner.

## Pages

Inertia pages should map clearly to backend controller responses.

Use the standard page names:

- `Index.vue`;
- `Show.vue`;
- `Create.vue`;
- `Edit.vue`.

Keep page folders aligned with route/resource structure.

Examples:

- `resources/js/office/pages/treasury/properties/Index.vue`;
- `resources/js/office/pages/treasury/assessments/Show.vue`;
- `resources/js/office/pages/treasury/settings/interest-rates/Index.vue`;
- `resources/js/counter/pages/property-tax/Index.vue`.

Pages may compose forms, tables, filters, and actions. They should not contain
business calculations that must also be correct on the server.

## Layouts

Admin and each portal own a default layout:

- Admin: `resources/js/admin/layouts/AdminLayout.vue` (signed-in pages, header in `<template #header>` with `PageHeader`) and `GuestLayout.vue` (sign-in and password pages);
- Office: `resources/js/office/layouts/Default.vue`;
- Counter: `resources/js/counter/layouts/Default.vue`.

Use the correct layout for Admin or the portal. Do not import the Office layout
into Counter or Admin.

The Office layout has embedded-mode support through `useIsEmbedded()`. Preserve
this when building screens that may be loaded inside another frame or host
system.

The Office navigation is built on the server, one navbar per module
(`App\Office\Navigation\OfficeNavigation::modules()`: Tesorería, Recursos
humanos, Administración). Office modules switched off for the entity
(`App\Enums\OfficeModule`, Pennant) are hidden. Each `NavigationModule` has a landing route, the
route-name prefixes it owns and its items. `NavigationBuilder` filters it for the
user and shares `navigation` as `{module, modules, items}`: the module the current
route belongs to (`null` on the dashboard), the modules the user can open, and the
current module's navbar. It also shares `navigationIndex` (a once prop with every
reachable link) for the shortcut search. Never hard-code menu items in Vue.
Navigation hrefs are server-generated strings, an intentional exception to the
Wayfinder rule below.

- **Add a link:** add a `NavigationItem` to its module, a label under
  `navigation.*` in `lang/es_CO/office.php`, and map its route in
  `RoutePermissionMap`. In Tesorería each tax has its own menus (`Predial`,
  `Procesos prediales`); what serves every tax goes in `Recaudo`, and
  `Parametrización` has a heading per tax. A group inside a group is drawn as a
  heading of its menu. Never put a screen of one tax in the menu of another.
- **Add a module:** add a `NavigationModule` with its index route (rendered by
  `ModuleIndexController` as `pages/modules/Index.vue`), list that route in
  `RoutePermissionMap::MODULE_INDEX_ROUTES` and add `modules.{key}` label and
  description. A module index has no permission of its own: it opens for anyone
  who can reach one of the module's links, and a module with no reachable link
  is hidden everywhere.
- **Pending work:** dashboard and module-index counters live in
  `App\Office\Navigation\PendingWork`; a counter is only computed for users
  who can open the page it links to, and a failing counter shows "—" instead of
  breaking the page.
- **Overflow:** the bar never wraps or widens the page. `useNavOverflow` measures
  the items and moves those that do not fit into a trailing "Más" dropdown (groups
  become headers there); below 768px everything goes into a single menu. The bar
  also clips with CSS until it is measured, and its dropdowns use Popper's fixed
  strategy so they are never clipped.
- **Embedded:** inside Financiero the bar is compact (`priv-navbar--compact`):
  no brand, user area or module switcher; "Inicio" posts `goToModuleIndex` to
  Financiero, and search results from another module open in a new tab.
- `office.root` is the dashboard (module tiles, pending work, recent activity,
  shortcut search) and the landing page after login.
Use `usePermissions().can('treasury.invoices.delete')` to hide buttons the
server would refuse; it is not a substitute for server-side authorization.
`PropertyTax.vue` is now a thin wrapper over `Default.vue`.
Controls that write (create buttons, edit/delete rows, toggles, confirm actions) take
a `permission` prop (`ConfirmAction`, `RowActions`, `ActiveToggle`, `InlineToggle`)
or are wrapped with `can('...')`, so users without the permission do not see
them. `FrontendPermissionNamesTest` checks every name used in the Vue sources
exists in the permission catalog.

## Shared Components

Shared components should have neutral contracts.

Currently useful shared components include:

- `ActionButtons.vue`;
- `Alert.vue`;
- `Alerts.vue`;
- `Copyright.vue`;
- `Filters.vue`;
- `FlashMessages.vue`;
- `Modal.vue` — generic confirm/dialog container, see
  [Confirming Destructive Actions](#confirming-destructive-actions);
- `Table.vue`;
- `TimeElapsed.vue`;
- paginator components.

When adding to shared, ask:

1. Can Admin, Office, and Counter all use this without importing their own types?
2. Is the component generic enough to keep stable?
3. Does it avoid hidden dependencies on a specific route prefix or domain model?

If not, keep it in Admin or the owning portal.

## Types

Use TypeScript types to mirror backend payloads.

Shared model types:

- `resources/js/shared/types/models/Tenant.ts`;
- `resources/js/shared/types/models/Domain.ts`;
- pagination, timestamps, soft deletes, database credentials, payment
  processors.

Office Treasury types:

- `Property.ts`;
- `PropertyRecord.ts`;
- `PropertyOwner.ts`;
- `PropertyTaxAssessment.ts`;
- settings types.

Counter types:

- `CounterPageProps.ts`;
- `CounterProperty.ts`;
- Counter user types (`models/CounterUser.ts`).

Do not import Office types into Counter pages if the Counter payload is censored
or structurally different. Create a Counter type.

## Routes From Vue

The project uses Wayfinder route helpers (Ziggy was removed).

Rules:

- route names in Vue must match backend route registration;
- do not hard-code URLs if a named route exists;
- update route prefixes when migrating controllers/routes;
- watch for transitional `org.*` route names and avoid spreading them into new
  isolated areas.

Example:

```ts
router.get(route(routePrefix + '.show', property.id));
```

This is acceptable when the file defines `routePrefix` near the top.

## Filters and Reloads

Current pages often use reactive filter objects and `router.reload`.

Keep this pattern for simple index filtering:

```ts
const filters = ref({
    search: route().queryParams.search || null,
});

watch(filters, (filters) => {
    router.reload({ data: { ...filters, page: null } });
}, { deep: true });
```

For more complex filters, consider a shared `Filters` component or a local
composition function, but do not over-abstract a single page.

## Forms and Actions

Use Inertia forms or existing local patterns for write screens.

Rules:

- keep validation on the backend;
- show backend flash messages through shared alert/flash components;
- report a non-field failure (a calculation that can't run, a record in the
  wrong state) by flashing it from the controller with the subapp prefix,
  `back()->with('office.error', $e->getMessage())`. The layout's
  `FlashMessages` toast shows it on whatever page the redirect lands on. Never
  return it as `withErrors(['error' => …])`: a page without its own
  `errors.error` alert drops it silently. Keep `withErrors` for field
  validation. When another page fixes the failure, also flash
  `office.error_action` (`{label, href}`; shared as `flash.errorAction`) and
  the toast links to it; property tax calculation failures go through
  `FlashesCalculationErrors::backWithCalculationError()`, which does this for
  a missing interest rate;
- avoid duplicating backend enum labels manually when the backend can provide
  maps;
- disable or indicate long-running actions when appropriate;
- keep route names centralized in a `routePrefix` constant.

### Dates

`shared/components/date-picker/DateField.vue` is a date written as `dd/mm/aaaa`
in any browser, drawn by the stylebook's `UiDateInput`. Its model is
`YYYY-MM-DD`, or empty while there is no whole date. `min` and `max` lock the
days outside them; the server still validates. The date arithmetic is in
`shared/dates/calendar.ts`, tested by `tests/Visual/calendar-dates.spec.ts`.

```vue
<DateField id="due" v-model="form.due_on" :min="today"></DateField>
```

The document management pages use it; the others keep the browser's field.

### Confirming Destructive Actions

Never build a page-specific confirm UI (inline button swaps, custom
show/hide state, `window.confirm`). Every confirmation dialog must render
through `resources/js/shared/components/Modal.vue`, which is a plain
Bootstrap `.modal`/`.modal-backdrop` pair controlled by Vue state (no
Bootstrap JS dependency), so it always matches the app's modal styling.

For a destructive action on a single row or resource, reuse
`resources/js/office/components/actions/ConfirmAction.vue` — it already
composes `ActionButton` + `Modal`. Do not write a new inline confirm
component for a new page; extend `ConfirmAction` if it is missing an option.

`resources/js/shared/components/ActionButtons.vue` (the top action bar) has
first-class support for common actions: `enableCreate`, `enableSubmit`,
`enableSearch`, `enablePdfExport`, `enableExcelExport`, and `enableDelete`
(confirms through `Modal` internally, then emits `delete`). If a page needs
one of these, use the prop/emit — do not drop a differently-styled button
into the generic `<slot>`. That slot exists only for controls that are truly
one-off and not worth generalizing; a styled `.btn-action` button placed
there instead of a first-class prop will visually clash with the rest of the
bar. If a new action bar button will be needed by more than one page, add it
to `ActionButtons` as a new prop/emit pair (matching the `.btn-action` SVG
icon style), not as a slot usage.

### Picking a Property for a New Document

Property-tax documents are created under a property
(`properties/{property}/invoices/create`). Their property-less listings keep
the gated `enable-create` button and open
`resources/js/office/components/property/PropertyPickerModal.vue` from
`@create`. The modal searches `office.treasury.properties.search` (same search
and permission as the property list) and visits the URL the caller maps the
picked property to:

```vue
<PropertyPickerModal v-model="pickingProperty" :target-url="(property) => create(property.id).url"></PropertyPickerModal>
```

The modal stays open, with a spinner on the picked card, until the visit
finishes. When the target create page can't open (e.g. the debt can't be
calculated), its controller flashes `office.error` back to the listing and the
layout toast shows it. It is built on the shared `Modal`.

Never send route names through query strings to make the property list act as
a picker.

## Styling

Counter uses Bootstrap 5 with Bootstrap Icons. Office, Admin and the Site use
Tailwind (see below); Office also uses the Ideal 10 stylebook.

Use SCSS entry files by portal:

- `counter.scss`;
- shared styles imported where appropriate.

Do not add Tailwind to Counter pages before their surface is
converted (Phase 6 of `docs/plans/ideal10-site-merge.md`).

## Counter Data Discipline

Counter pages must be designed around safe payloads.

Do not assume an Office model serialized to JSON is safe for Counter. Counter
types and pages should receive only the fields users are allowed to see.

Examples of sensitive areas:

- owner identification numbers;
- owner names;
- tenant payment credentials;
- internal transaction state;
- deleted/soft-deleted records;
- admin-only tenant fields.

## Migrating a Frontend Page

1. Locate the old page on `main` or in `pages_`.
2. Identify the owner (Admin, Office, or Counter).
3. Create the page under the correct `pages` tree.
4. Replace old layout imports.
5. Replace old component imports with Admin/portal or shared imports.
6. Create or update TypeScript types.
7. Update controller `Inertia::render()` path.
8. Update route names used in Vue.
9. Remove old page only when no route/controller references it.
10. Run `npm run build` or the relevant frontend check.


## Tailwind and the stylebook in Office

Office has no Bootstrap: `resources/css/office-tailwind.css` is Tailwind 4 with
Tailwind's own preflight plus `@ideal10/stylebook/tailwind.css` (the `ui-*`
component classes, tokens, theme keys such as `bg-primary-soft` and the font).
`resources/js/office.ts` calls `configure({ locale: 'es', linkComponent: Link })`
once, so every stylebook link moves with Inertia, and toasts and `confirm()`
mount themselves.

- utilities have no prefix; only the Office sources are scanned
  (`resources/js/office/**`, `resources/js/shared/components/**`, the Blade root).
  Add an `@source` when Office code lives elsewhere;
- use the stylebook components (`UiButton`, `UiTable`, `UiSearchPage`,
  `UiFormPage`...) and Tailwind utilities, never `btn`, `form-control`,
  `d-flex` or `data-bs-*`;
- the shared page components (`ActionButtons`, `Modal`, `Table`, paginators,
  `FormPage`, `FilterField`, `ConfirmAction`...) are built on the stylebook and
  keep their props; icons are the stylebook's (`UiIcon`), and
  `shared/stylebookIcon.ts` translates a Bootstrap Icons name.

## Tailwind (site, new Admin, restyled Counter)

Tailwind 4 (`@tailwindcss/vite`, `@tailwindcss/typography`) is installed with
CSS-first config. Each Tailwind surface has its own entry that imports
`resources/css/ideal10/components.css` (shared design-system classes):
`resources/css/site.css` for the marketing site and `resources/css/admin.css`
for Admin (which also imports `ideal10/admin-shell.css`). The Bootstrap surfaces keep their
SCSS entries untouched until they are converted, so Tailwind's preflight never
touches them.

### Tailwind in Counter (`counter-restyle`)

The Counter has two complete designs, picked per request by the
`counter-restyle` tenant feature (off by default;
`php artisan tenants:feature counter-restyle --tenant=<id> --on`):

- off: `resources/views/counter.blade.php`, `resources/js/counter.ts`,
  `resources/css/counter.scss` and the Bootstrap pages under
  `resources/js/counter/{pages,components,layouts}`, as before;
- on: `resources/views/counter-tailwind.blade.php`,
  `resources/js/counter-tailwind.ts`, `resources/css/counter-tailwind.css` and
  the IDEAL.10 pages under `resources/js/counter/tailwind/{pages,components,layouts}`.

`App\Counter\Http\Middleware\HandleInertiaRequests` chooses the root view and
adds `-restyle` to the asset version, so flipping the flag reloads open pages.
Controllers render the same page names either way, so **a new or changed
Counter page needs both versions**; `tests/Counter/Unit/CounterRestylePagesTest`
fails when the page sets differ or a Tailwind page imports a Bootstrap one.
The Tailwind entry uses the `tw:` prefix, ships preflight (no Bootstrap
underneath) and a few `ct-*` component classes (cards, buttons,
fields, tables). Icons stay on the Bootstrap Icons font. When every tenant has
the flag on, delete the Bootstrap set and the flag.

### AMS welcome page while the Site is dark

Until a domain is listed in `APP_SITE_DOMAINS`, `/` on the admin domains is
main's welcome page (`App\Http\Controllers\WelcomeController`), with its own
Bootstrap bundle: `resources/views/welcome.blade.php`, `resources/js/welcome.ts`,
`resources/css/welcome.scss` and `resources/js/welcome/pages/Welcome.vue`. It
links to Admin with a plain link (full page load), since Admin is another
bundle. Delete it after the Site cutover.

`resources/js/office/components/tailwind/Modal.vue` is the Office Tailwind
dialog (ported from the Admin modal; `v-model`, `title`, `size`
`md|lg|wide`, `subtitle`/`toolbar`/`footer` slots). Its height is capped at the
viewport and only the body scrolls. `PropertyPickerModal` is its first user,
covered by `tests/Visual/office-property-picker.spec.ts`.

### Admin conventions

- Pages are found by `resources/js/admin.ts` under `admin/pages/**`. The Blade
  root preloads the page file, so run `npm run build` before PHP tests that
  render a new page.
- UI text goes through `__()` (template global) or `useTrans()` in script,
  with keys in `lang/es.json` and `lang/en.json`.
- Hide actions the user cannot take with `can('<section>.<action>')` (template
  global) or `useCan()`; sections come from `App\AdminNavigation`. The routes
  still enforce the same permissions.
- Use Wayfinder imports (`@/actions/...`, `@/routes/...`) for every link and form.

# Office UI Audit

Generated during Phase 1 of the Office (then Private) UI refactor. Covers all active pages
under `resources/js/office/pages/` (then `resources/js/private/pages/`) and all Office models.

---

## 1. Duplicated Markup Patterns

### Form structure (Create / Edit pages)

Every form page duplicates:

```html
<form class="px-3" @submit.prevent="form.post/put(route(...))">
    <div class="row g-3 mb-3">
        <FilterField ... />
    </div>
    <button type="submit" class="btn btn-primary btn-sm" :disabled="form.processing">
        Crear / Guardar
    </button>
</form>
```

Pages affected: all 14 settings Create/Edit pages.

Problems:
- `FilterField` has no validation error display — server errors are silently lost.
- Submit button label varies inconsistently ("Crear", "Guardar").
- `form.processing` disable logic repeated everywhere.
- No `wasSuccessful` feedback, no dirty-state indicator.
- Bootstrap grid classes (`col-12 col-md-6`) embedded directly in page templates.

### Index page structure

Every index page duplicates:

```html
<PageToolbar> <FilterField ... /> </PageToolbar>
<EmptyState v-if="..." />
<Table v-else :headers="[...]">
    <template #rows> <tr v-for="..."> ... </tr> </template>
</Table>
<PaginatorLinks v-if="..." :paginator="..." />
```

Pages affected: all 9 settings Index pages + properties/assessments Index.

### ActionButtons

Resolved. Navigation buttons are links to a real parent page, never `history.back()`:

- Show, Edit and Create pages carry "Nuevo" as a link (`create-href`, a Wayfinder URL, plus `create-route`, the route name, on `ActionButtons` or `FormPage`), shown only when that route name is in the shared `auth.creatableRoutes`. Singleton pages (document settings, persuasive-invoice template), properties, assessments and fiscal units have no create page and omit it.
- Button order (fixed by `ActionButtons`): Nuevo, Guardar, Buscar (`search-href`), Editar (`edit-href`), Eliminar, Exportar PDF/Excel, the default slot (downloads first, then page-specific buttons), Nueva ventana, Duplicar ventana, Atrás (`back-href`), and last the `after-back-btn` slot for exit-like buttons. Never put a custom button after "Atrás" unless it is exit-like.
- Index pages: `<ActionButtons enable-create @create="...">`, no "Atrás" (they are module roots), except lists nested under a property (`back-href` to the property).
- Create/Edit pages: `back-href` to the resource Index (or its Show when it has one), on `ActionButtons` or `FormPage`.
- Show pages: `search-href` to the resource Index ("Buscar"), and `back-href` when the page is nested.
- Custom actions in the bar use `ActionBarButton`/`ActionBarLink` (`btn btn-action`), and `ConfirmAction` with `bar`, so the whole bar looks the same.

---

## 2. Formatting Calls

The `$print` global plugin (`resources/js/shared/format_plugin.ts`) is well-structured
but only accessible as a Vue global (`$print`) — not importable as a composable.

Usages found across active pages:

| Call | Usage |
|------|-------|
| `$print.dates.datetime(v)` | Assessment created_at, updated_at |
| `$print.dates.month(v)` | Statute interest_start_month |
| `$print.numbers.currency(v)` | Property appraisal values, assessment totals |
| `$print.numbers.decimal(v)` | Assessment totals, property values |
| `$print.numbers.float(v)` | Rate values, percentages |
| `$print.properties.recordEconomicDestination(r)` | Property record cells |
| `$print.properties.recordArea(r)` | Property record cells |

**Gap**: `$print` cannot be used outside of Vue component templates (e.g., in composables
or utility functions) without importing `Print` from `format_plugin.ts` directly.
Pages do not import it directly — they rely on the global. This coupling to the
global properties system makes migration to composables harder.

---

## 3. Route Generation

All 38 active pages use Ziggy `route()`. Every page declares a `routePrefix` constant:

```ts
const routePrefix = 'office.treasury.property_tax_settings.statutes';
```

Then uses it as: `route(routePrefix + '.store')`, `route(routePrefix + '.edit', id)`, etc.

**73 `route()` calls** across active pages.

Wayfinder is installed (`@laravel/vite-plugin-wayfinder`) but not yet used in any page.

---

## 4. TypeScript Gaps

| Issue | Location |
|-------|----------|
| `form` fields typed inline as `null as string \| null` — no reusable form types | All Create/Edit pages |
| `interestRate Create.vue` — no TypeScript types on form fields at all | `settings/interest-rates/Create.vue` |
| `Property.id` typed as `number` — should be `string` (ULID) | `types/treasury/Property.ts` |
| No TypeScript type for `AssessmentDetailRow` props | `pieces/AssessmentDetailRow.vue` |
| No TypeScript interfaces for `ActivatableResource` or `ArchivableResource` | missing |
| Settings resource types missing `is_trashed` field (uses SoftDeletes currently) | multiple settings types |

---

## 5. Lifecycle Usage

### Current state

All resources currently use SoftDeletes + `TrashedAttribute` (computed `is_trashed`).
Frontend uses `InlineToggle` with `invert` prop — active state is the inverse of deleted state.

```html
<InlineToggle invert v-model="statute.is_trashed"
    @update:model-value="router.patch(route(routePrefix + '.trashed_toggle', statute.id))"
/>
```

**49 occurrences** of `is_trashed` / `trashed_toggle` / `InlineToggle` across active pages.

### Model classification

#### Config resources → migrate to `is_active`

These are settings/reference data with user-controlled enable/disable:

| Model | Path | Currently |
|-------|------|-----------|
| Statute | `PropertyTax/Statute.php` | SoftDeletes + TrashedAttribute |
| Concept | `PropertyTax/Concept.php` | SoftDeletes + TrashedAttribute |
| InterestRate | `Treasury/InterestRate.php` | SoftDeletes + TrashedAttribute |
| InterestDiscount | `PropertyTax/InterestDiscount.php` | SoftDeletes + TrashedAttribute |
| IncentiveDiscount | `PropertyTax/IncentiveDiscount.php` | SoftDeletes + TrashedAttribute |
| CurrencyUnit | `Treasury/CurrencyUnit.php` | SoftDeletes + TrashedAttribute |
| CurrencyUnitValue | `Treasury/CurrencyUnitValue.php` | SoftDeletes + TrashedAttribute |
| CurrencyUnitRange | `Treasury/CurrencyUnitRange.php` | SoftDeletes (no TrashedAttribute) |
| PropertyType | `Treasury/PropertyType.php` | SoftDeletes (no TrashedAttribute) |

#### Transactional resources → keep SoftDeletes (archivable)

These are operational records requiring historical integrity:

| Model | Path |
|-------|------|
| Property | `Treasury/Property.php` |
| PropertyOwner | `Treasury/PropertyOwner.php` |
| PropertyRecord | `Treasury/PropertyRecord.php` |
| Assessment | `PropertyTax/Assessment.php` |
| AssessmentDetail | `PropertyTax/AssessmentDetail.php` |
| AccountStatement | `PropertyTax/AccountStatement.php` |
| Invoice | `PropertyTax/Invoice.php` |
| ClearanceCertificate | `PropertyTax/ClearanceCertificate.php` |
| Forgiveness | `PropertyTax/Forgiveness.php` |
| ConceptCap | `PropertyTax/ConceptCap.php` |
| ConceptRateFilter | `PropertyTax/ConceptRateFilter.php` |
| MassAccountGeneration | `PropertyTax/MassAccountGeneration.php` |
| PayrollSheet | `HumanResources/PayrollSheet.php` |

#### Unclear / defer

| Model | Notes |
|-------|-------|
| EconomicDestination | SoftDeletes, not yet in active UI |

---

## 6. Inconsistent Patterns

| Pattern | Inconsistency |
|---------|---------------|
| `ActionButtons` props | Some pages pass `enable-create disable-go-back`, some pass nothing |
| Form submit labels | "Crear", "Guardar", "Crear estatuto", inconsistent |
| Filter `watch` depth | Most use `{ deep: true }` on filter ref, some are missing it |
| `routePrefix` format | Most use full prefix, `interest-rates/Create.vue` has no ActionButtons at all |
| Error handling | Zero pages display Inertia validation errors from `form.errors` |

---

## 7. Components to Create (Phases 2–3)

### Phase 2 — Component skeleton

| Component | Purpose |
|-----------|---------|
| `components/layout/PageHeader.vue` | Page title + subtitle slot |
| `components/layout/PageSection.vue` | Content section with optional title |
| `components/layout/PageContainer.vue` | Scrollable content wrapper with padding |
| `components/state/LoadingState.vue` | Animated skeleton / spinner placeholder |
| `components/state/ErrorState.vue` | Error display with optional retry slot |
| `components/state/SuccessState.vue` | Success confirmation display |
| `components/actions/ActionButton.vue` | Single action button with icon + label |
| `components/actions/ConfirmAction.vue` | Inline confirmation (replaces browser confirm) |
| `components/actions/DropdownActions.vue` | Bootstrap dropdown for row actions |
| `components/status/StatusBadge.vue` | Colored pill for lifecycle/status display |
| `components/status/StatusIndicator.vue` | Colored dot indicator |

Existing components to move to subdirectories:
- `EmptyState.vue` → `components/state/EmptyState.vue`
- `FilterField.vue` → `components/filters/FilterField.vue`
- `InlineToggle.vue` → `components/status/InlineToggle.vue`
- `PageToolbar.vue` → `components/layout/PageToolbar.vue`

### Phase 3 — Form components

| Component | Purpose |
|-----------|---------|
| `components/forms/FormPage.vue` | Form page shell with layout + submit handling |
| `components/forms/FormSection.vue` | Bootstrap row wrapper for field groups |
| `components/forms/FormField.vue` | Label + input + error display wrapper |
| `components/forms/inputs/TextInput.vue` | Text input with error state |
| `components/forms/inputs/NumberInput.vue` | Number input |
| `components/forms/inputs/SelectInput.vue` | Select with options prop |
| `components/forms/inputs/DateInput.vue` | Date input |
| `components/forms/inputs/MoneyInput.vue` | Currency input |
| `components/forms/inputs/BooleanInput.vue` | Checkbox with label |
| `components/forms/SubmitBar.vue` | Sticky bottom bar with submit button + processing state |

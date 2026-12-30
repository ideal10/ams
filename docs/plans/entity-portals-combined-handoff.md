# Handoff: combined entity-portals feature

`feature/entity-portals` was rewritten to contain, on top of the old entity-portals tip `83108216`, the work of four stack branches, so that it can land first. It is meant to change no behaviour except restyling and quality of life, with the exceptions listed under "Open items".

## What it contains
- **tenant-settings** (stack layer 3): all 34 commits, over `treasury-transaction-interim-log` (layer 2, not included).
- **admin-command-runner** (layer 4): all 4 commits.
- **pdf-document-restyle** (layer 5): 21 of 22 commits. `4fc1f719` (the dark-landing flag and the `pdf/classic` copies) was skipped, so the document kit is always on; its docs were rewritten.
- **office-stylebook**: 29 of its 38 commits (`document-management..office-stylebook`), picked or adapted.
- One layer-2 commit, `9514be2d`, trimmed to the single `tenant-settings` flag (`TenantFeature`, `EnsureTenantFeature`, `tenants:feature`, `config/features.php`).
- Follow-ups: the command runner is on by default (`ADMIN_COMMAND_RUNNER_ENABLED` removed), and `tenants:copy-settings` is replaced by the tenant migration `copy_central_settings_into_the_tenant_database`.

## Skipped and dropped
- Nine stylebook commits became empty because they only touched screens from layers 2 to 10: dm-components-a, dm-components-b, ia-components-a, ia-components-b, dm-pages-loans-locations-retention-transfers, treasury-ica-tax, `a6e39b71` (Bootstrap-era document-management icon and stylesheet), `4558b65e` (stylebook v0.3.2, already in the dependency commit), `3658748e` (Counter ICA activity picker).
- Files dropped inside picked commits because they only exist in other layers: `PropertyPickerModal`, `DateField`, `IdentitySignIn`, the `DocumentManagement` layout, the `dm`, `ia` and `qd` components, every `mipg/*` page, the ICA pages, and the layer-2 `financiero-postings` and `taxpayer-accounts` pages. Also left out: `ArchiveSetupNotices` and `IaRecordStepper`.
- Tailwind is not in this base, so the minimum was added: `tailwindcss`, `@tailwindcss/vite`, `@ideal10/stylebook#v0.3.2`, the vite plugin and the stylebook `office-tailwind.css` entry.

## Reconciled by hand
The stylebook rewrite was written on top of later layers, so these were put back to this base's behaviour:
- **Property picker flow:** the property-less lists (account statements, agreements, authorized invoices, clearance certificates, exemptions, forgiveness, invoices, persuasive invoices) keep "pick a property from the list" through `to_route`; `properties/Index` keeps `to_route`, `back_href` and its error alert.
- **Error alerts:** `page.props.errors.error` alerts re-added on the Create and Show pages (layer 2 had moved them to a toast).
- **Ziggy:** `@routes` and `ZiggyVue` restored in the Office entry, because `properties/Index` still calls `route()`.
- **Agreement Show:** layer 2's ledger progress and posting UI removed.
- **Others:** `CalculationDebug` without the picker; `FlashMessages` without `errorAction`; `OfficeNavigation` gained the `featureActive()` helper.

## Open items
a. **`tenant-settings` Pennant flag is still off by default** (undecided). To remove it: drop `TenantFeature` and its gating, plus the dark-landing commits `a3efd8c8`, `cad090bf`, `d32bfce0`, `da9452f6`, `edbd6e8a` (central fallback, Office editor gating, Admin tenant form, docs), then read `EntitySetting::current()` and `ElectronicPaymentService` from the tenant tables only.
b. **Counter clearance certificate download for citizens** (`a2f554b1`) is new public behaviour and ungated (undecided).
c. **Command runner is on for every Admin user** when `ADMIN_COMMAND_RUNNER_USERS` is empty; the menu link and `command-runs` routes were previously hidden.
d. **Copy migration** was only tested by calling the migration class, never through a real `tenants:migrate`. It no longer writes the `imported` activity-log entry and no longer warns about orphan central payment rows.
e. **`package-lock.json` was hand-merged** (npm refused remote fetches); run a normal `npm install`.
f. **Verification was partial:** no full suite and no browser check. Targeted runs: 242 passed and 32 failed (all one missing-import bug, fixed), then 54 passed, 198 passed (controllers and Counter) and 121 passed (after the follow-ups). `vue-tsc` is at 79 errors against a baseline of 222 on the old tip, with none new.
g. **Docs may still mention layer-2 context** (ledger, posting log) in the tenant-settings plans.
h. **Not restacked:** `treasury-transaction-interim-log`, `ideal10-site-merge`, `ideal10-oauth-sso`, `parties`, `ica-tax`, `document-management` and `office-stylebook` still sit on the old entity-portals tip `83108216`, which was deliberately not backed up. Layer 3 to 5 commits now exist twice (old stack and this branch).
i. **Remnants on this base:** Ziggy and the Bootstrap-based shared components (`Alert`, `Filters`) used by Admin and Counter stay; Office pages are on the stylebook.

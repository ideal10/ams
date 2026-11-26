# Changelog

All notable changes per tag. Releases are tagged with calver, `YYYY.M.N`
(`N` counts releases within the month, starting at 0). The 0.2 line was
re-tagged from `v0.2.N` to calver by tag date; v0.1.x tags are unchanged
legacy history.

## [2026.11.0] - 2026-11-25

ci: build once, promote by tag, and eCollect agreement installments

- Two images per commit: `ams-app` (FrankenPHP and queue workers under supervisord, replicated behind the load balancer) and `ams-schedule` (migrations, then the scheduler; exactly one).
- Wayfinder routes and Vite assets built on app node boot from runtime variables; `.env.build` and the per-environment env files removed.
- Deploy workflow: main builds `sha-<commit>` images and deploys staging; a calver tag (`YYYY.M.N`) promotes the same digests to production; manual runs roll back or preview branches. Replaces the `staging` branch workflow.
- Releases are tagged with calver (`YYYY.M.N`); the `v0.2.N` tags were renamed by tag date.
- Staging is redeployed only once `COOLIFY_STAGING_TAG` is set (no more `staging` default); until then a push to `main` only builds and tags the images.
- Central and tenant migrations run on schedule node boot; scheduled commands run on one server.
- `/up` health check now served (it was silently dropped by `withRouting(using:)`).
- Node 24 in CI and the dev image; PHP extensions compiled once in the image and unused PDF tooling dropped; Docker Hub login before pulling base images; the tests workflow is reusable.
- eCollect service code 04 reads a Financiero agreement installment: a setting for the code, answering and recording the payment, naming the document a payment without a payable settles, and listing the installments paid online.
- IPU persuasive invoice template set in Nimbus Sans Narrow on one page, with San Juan de Arama's signers; dompdf loads fonts bundled in `resources/fonts`.
- Account statement: the collection account line is dropped from the note and the footer is no longer cut by the bottom margin.
- Wayfinder routes generated through the Vite plugin; frontend dependencies updated.
- Tests: one tenant database per process, `paratest` for parallel runs, and fixes for the Wompi, DFU, statute, bridge and user model tests.

## [2026.10.10] - 2026-10-30

feat(private): per-module navbars, dashboard and background job logs

- Per-module staff navbars and a staff dashboard as the landing page; coming-soon placeholder pages removed.
- Rate per mille input on property mutation inscriptions.
- IGAC import details filterable and searchable; background jobs show completed-with-errors and filterable logs.
- Shared activity subject labels helper.

## [2026.10.9] - 2026-10-27

feat(treasury): settled years, exonerations, exemptions and property mutations

- Settled fiscal years are excluded from property tax debt; forgiven years settled and prescriptions authorised by proof document; exonerations and exemptions, with migrate:dfu importing legacy ones.
- Manual property mutation (Cancela and Inscribe) schema, models, validation, apply and annul, editor and inspect command.
- Activities tagged inside an audit context scope.

## [2026.10.8] - 2026-10-24

feat(treasury): payment agreements lifecycle and conventional commit lint

- One live payment agreement per property and fiscal year, installment generation and progress, filters, Excel export and installment payment slips.
- Agreement payments booked in Financiero accounting, with payment method, bank account and date captured.
- Aplica Rezago statute option and a rebuilt cap debug tool; clearance certificates track their creator.
- Conventional commit lint on communal branches and a shared VS Code folder.

## [2026.10.7] - 2026-10-19

feat(authorization): add private permissions, roles, audit trail and server navbar

- Private permission catalog, roles and tenant tables, with route permission enforcement on staff routes and a roles and staff assignment UI.
- Audit of sensitive models, role changes, mass runs and system writes.
- Private navbar built on the server from the user's permissions.
- Search on document list pages, SearchesByProperty trait and recomputed missing previous years as law-cap baselines.

## [2026.10.6] - 2026-10-14

feat(ecollect): log ERP Agent queries and mirror invoices

- Answered and failed ERP Agent queries are logged and every NotifyPayments call is kept as an electronic payment.
- Property tax invoices mirrored into Financiero's tesoliquidapredial; account statement API serves property, owners and year records.
- Per-setting ERP Agent service codes and service code and consecutive read from the Reference2 barcode field.

## [2026.10.5] - 2026-10-14

feat(ecollect): add ICA payments and paz y salvo cash receipts

- IcaPayment payable for electronic ICA payments, an optional ICA service code on eCollect settings and ICA payments posted as cash receipts in Financiero.
- eCollect serves ICA installments and verifies NotifyPayments.
- Paz y salvo form warns about debt and records and validates the cash receipt; admin saves tenant logo and signature uploads.

## [2026.10.4] - 2026-10-12

refactor(dfu): review fixes, legacy timestamps and rural law cap exclusion

- One source-connection builder, one transaction per entity, aggregated sentinel warning, run metadata and reports of unknown clearance purposes and owner document types.
- Legacy timestamp rules moved into a unit-tested LegacyTimestamps class; imported statements have no expiry and follow the selected years.
- Law caps do not apply to rural properties of 100 hectares or more; one definition of the default exempt destinations.
- Docker Hub login before the staging build; service token minting extracted into an action.

## [2026.10.3] - 2026-10-09

feat(treasury): law cap timing and dfu run reporting

- Law 1995 joins Law 44 only in the year after Law 44 bound; statute round-to-thousands honoured; closed fiscal years keep their recorded rate while the open year uses configured rates.
- Newest version of a fiscal year's property record used in calculations.
- migrate:dfu per-tenant results table, --json output, distinct exit codes, and persuasive notices imported as staff-only documents without a due date.

## [2026.10.2] - 2026-10-08

feat(dfu): stricter options and gateway payment history import

- Options that nothing read dropped; contradicting options rejected; --only-v1-tenant for central mode.
- Gateway payment history imported for reference without changing paid status.
- Destinations exempt from the law caps become a data point of each cap.

## [2026.10.1] - 2026-10-08

feat(financiero): add ICA wage floor, shared tables and ecollect voucher data

- ICA minimum wage floor read from treasury parameters; administrative charge and debit account sent with the electronic payment voucher.
- Debounced table search, ResourceTable in the table-pub design, whole-property assessment listing with in-browser search and sort, newest-first liquidation table.
- Third-party-safe session cookie for the Financiero embed; test workflow on PHP 8.5.

## [2026.10.0] - 2026-10-08

feat(treasury): index redesign, shared labels and PHP 8.5

- Invoice, account statement and clearance certificate index columns redesigned, with ActionButtons on certificates.
- Real-time totals card on assessment fiscal-year tables and shared property-tax lookup labels.
- Persuasive-invoice migrations folded into the master schema; dev and deploy images and the platform constraint moved to PHP 8.5.

## [2026.9.0] - 2026-09-02

feat(treasury): persuasive invoice runs, templates and namespace flatten

- Command to create a persuasive invoice generation for a tenant; delete, regenerate and retry actions.
- Persuasive invoices without a batch, manual single-property creation and a tenant-selectable PDF template built on shared partials.
- Destructive confirmations routed through a shared Modal; App\Shared namespace flattened into App.

## [2026.8.3] - 2026-08-18

feat(treasury): payment agreements and authorized invoices

- Native Inertia UI for property tax agreements, agreement abonos and authorized invoices, with cross-property index pages and Gen-1 data backfill.
- Property invoice-history panel with PDF export.
- ElectronicPaymentGateway interface with a real Wompi gateway; Financiero contabilidad voucher for electronic payments.
- Activitylog groundwork replaces private_user_id on PropertyTax documents.

## [2026.8.2] - 2026-08-15

refactor(treasury): introduce Concept and ConceptRate models

- RateSetting renamed Concept with ConceptRate extracted; assessment details link to ConceptRate; schema squashed into the tenant migration.
- ConceptRateController, rates UI rebranded from vigencias to tarifas, cap details in popovers and updated PDF templates.
- migrate:dfu supports tenant re-migration; tenant storage directory deleted with the tenant.

## [2026.8.1] - 2026-08-09

feat(treasury): add Money value object and eCollect ERP Agent

- Money value-object cast and factory; PropertyTax calculators and models converted to Money; currency display rounded up to whole pesos.
- TranslatableException with i18n-backed messages; rate setting, cap and filter labels served from backend i18n.
- Per-provider electronic payment webhook controllers and the first eCollect ERP Agent inbound endpoints.
- Dismissable FlashMessages replace Alerts.

## [2026.8.0] - 2026-08-02

feat(treasury): applied rate caps snapshot and treasury property tax pages

- Applied rate caps are snapshotted on assessment details; lookups memoised and details bulk-inserted.
- Treasury property tax pages rebuilt with the Private redesign layout.
- Persuasive invoice generation date pinned and legal notifications deduplicated by consecutive.
- Flash errors on the admin and Private login pages; public registration validates email and collects identification details.

## [2026.7.5] - 2026-07-27

feat(public): module console home, welcome redesign and Private login

- Public home redesigned as a functional module console; central welcome page redesigned as a split editorial layout.
- Private login page and authentication flow.
- Financiero bridge assessments accept an optional fiscal year and report owner count.

## [2026.7.4] - 2026-07-21

feat(treasury): clearance certificates, payroll sheets and image migration

- Clearance certificate and debt forgiveness in the Private treasury UI.
- Payroll sheet schema, models, CRUD and Vue pages; historical payroll sheets migrated in migrate:dfu.
- v0.1 tenant firma and imagen images migrated; statute, rate setting and property-record lookups memoised in migrate:dfu.
- Financiero tenant host resolved through a network alias; dedicated audit bridge endpoint.

## [2026.7.3] - 2026-07-15

feat: financiero bridge API and public help centre

- AMS-side API surface for the financiero bridge: property, owner and assessment lookup, property type and economic destination on property search.
- Bridge setup moved to manual companion commands, with simplified configuration and tenant-domain resolution.
- Public help centre with a property tax guide, property search tutorial, tenant NIT in the footer and a redesigned home page.
- Rate settings and statutes UI cleanup.

## [2026.7.2] - 2026-07-09

feat(treasury): v0.1 PDF parity and PersuasiveInvoice

- Financiero database connection and treasury parameters adapter.
- GS1-128 barcodes, invoice and notice business rules, automatic annulment of expired invoices.
- v0.1 look restored for invoice, account statement and persuasive notice PDFs, with .docx export.
- MassInvoice renamed PersuasiveInvoice; PersuasiveInvoice model, document generation service, Cartera sheet and public legal notifications rebuilt on mass invoice generations.

## [2026.7.1] - 2026-07-06

feat(treasury): property data import and mass statement exports

- Property data import: typed imports, fixed-width IGAC R1, R2 and RES parsers, mutation applier, queued job with per-line audit, controller and UI.
- Cartera-parity sheets in the mass statement export, consecutive and owner columns in the mass invoice export, bundle PDF view and bundle state columns.
- ICA and vehicle tax service cards on the citizen portal home.

## [2026.7.0] - 2026-07-06

refactor(private): treasury navigation, shared formatters and mass generation schema

- Private root redirects to treasury; central welcome page redesigned with a shared BrandBar and a refined public design system.
- Wayfinder replaces route() across treasury and admin pages; subapp-aware login redirects.
- Shared number formatters; AssessmentController and legacy PDF blades removed; mass generation schema squashed into the base tenant migration.

## [2026.6.4] - 2026-06-30

refactor(treasury): gross and net value on assessment details and public portal restyle

- uncapped_value replaced by gross_value and net_value on assessment details and calculation results.
- Public portal restyled with the emerald design system, rate-type labels, a clearer assessment table and a flash banner.
- raw_error removed from shared Inertia flash props.

## [2026.6.3] - 2026-06-23

refactor(treasury): rename to FiscalUnit and migrate to Wayfinder

- CurrencyUnit renamed to FiscalUnit across models, controllers, schema, routes, Vue pages and tests.
- Properties, assessments and account-statements pages migrated to the Private component system, with ErrorAlert, RetryAction and useResourceChannel.
- Public portal gains a formatting module and ResourceCards, and moves from Ziggy to Wayfinder.

## [2026.6.2] - 2026-06-20

feat(private): electronic payments and the Private UI component system

- Electronic payment settings CRUD, payment status broadcast event and an Ecollect payment service with webhook controller and year-filtered invoice generation.
- Property-tax electronic payment flow with a real-time result page on the public portal.
- Private UI component skeleton, form layer, table infrastructure, formatting utils and lifecycle contracts (is_active for config, SoftDeletes for transactional).

## [2026.6.1] - 2026-06-18

feat(treasury): statute-driven law caps and the MigrateDFU command

- Rate caps with priority ordering; Law 44 of 1990 and Law 1995 of 2019 cap callables; statute-driven due date with leniency offset.
- administrative_charge on invoice and account statement models.
- MigrateDFU artisan command with integration tests, populating administrative_charge, falling back to PropertyTaxDueDateResolver and using statute-level law caps.
- PII-redaction service for public routes; calculator engine improvements and v0.2 test infrastructure.

## [2026.6.0] - 2026-06-12

refactor(treasury): property tax domain, tenant tests and financiero user adapter

- Treasury property tax domain reorganised, with the calculation flow separated and Private controller names aligned.
- Financiero user adapter replaces the FinancieroUser model; payroll sheets renamed.
- Telescope and Pulse migrations, updated Spanish localisation, TenantTestCase for unit tests and a streamlined test workflow.
- Factories and migrations for the property tax models.

## [2026.5.0] - 2026-05-24

build: staging CI, Docker rewrite and treasury settings

- Property Tax Assessment and Account Statement management.
- Treasury settings for interest rates and property types.
- Staging deployment workflows (Docker Compose, .env.staging build secret, nixpacks) and a Laravel Sail Docker rewrite with Nginx and PHP configuration.
- Telescope and Pulse links in the admin layout.

## [2025.9.0] - 2025-09-27

refactor: project structure, Sail, TypeScript frontend and Treasury rename

- Laravel Sail setup, folder structure documentation and restructured route files and namespaces.
- Frontend rewritten in TypeScript and Bootstrap in place of Flowbite; cross-domain tenancy redirect disabled.
- Tesoreria module renamed Treasury and organization frontend moved; unused blade templates removed.
- Property tax assessment work in progress.

## [2025.5.0] - 2025-05-28

feat(facturas): v0.2 baseline from the financiero_ams fork, mass invoices and resolutions PDF

- Baseline of the v0.2 line: this tree forks from the March 2025 state of v0.1, so it does not yet contain the later v0.1.x features (persuasive invoice, Docker build, barcode 8020, San Juan format), which v0.2 reimplements in the following tags.
- Merge of the financiero_ams branches, FinancieroAuth middleware cleanup and cobro_papeleria saved on legacy liquidations.
- Mass invoice creation with validation, error handling and bulk PDF generation; bulk resolutions PDF with limits and ordering.
- Barcode type and styling on the predial invoice, planillas rawPlanilla fixes and tenant disk configuration removal.

## [0.1.17] - 2026-09-10

feat(persuasive-invoice): multi-owner, barcode 8020, San Juan format and pagination

- Multi-owner persuasive invoice with consecutive number.
- Barcode reference 8020 and verification code for collection type.
- San Juan persuasive format; pagination for statements and invoices.

## [0.1.16] - 2026-05-19

build: Docker build and deployment

- Docker build files, deployment webhook and Caddy/CORS/proxy configuration.
- PreventRequests middleware for service unavailability.

## [0.1.15] - 2026-04-28

feat(persuasive-invoice): persuasive invoice module, Excel reports and cartera

- Persuasive invoice module and PDFs.
- Excel reports for facturas and cartera predial; Word download.

## [0.1.14] - 2026-03-19

feat: tenant images and CSP, central auth, financial liquidation

- Tenant image handling and Content-Security-Policy middleware.
- Central authentication and multi-tenancy routes.
- Financial liquidation with rounding utilities; matricula inmobiliaria; duplicate-invoice guard.

## [0.1.13] - 2025-08-28

feat(liquidation): bomberil and ambiental norma, IGAC soft delete

- Bomberil and ambiental norma with an interest toggle.
- Soft delete of predios and owners on IGAC update.
- GitHub templates, utility payments test, invoice and statement PDF wording.

## [0.1.12] - 2025-05-28

feat(facturas): mass invoice generation and resolutions PDF

- Mass invoice generation refactor with batching and error handling.
- Bulk resolutions PDF and resolution grouping per notification.

## [0.1.11] - 2025-04-22

feat: payment webhooks, Windows/Horizon fix and prescripciones PDF

- eCollect payment processing as a webhook and a pay-predial-transaction tenant command.
- Horizon fix for Windows, duplicate predios fix on IGAC update.
- Prescripciones table, store logic and PDF view.

## [0.1.10] - 2025-01-29

refactor(tenancy): tenant controller, planillas and migration pruning

- Tenant controller and tenant refactor.
- Reordered and pruned tenant migrations; PredialIgacUpdate.

## [0.1.9] - 2025-01-13

refactor: project structure, namespaces, Pulse and Telescope

- Restructured helpers, policies and namespaces.
- Pulse and Telescope, planillas, unified predial tax refactor, dependency updates.

## [0.1.8] - 2024-12-13

refactor(payments): eCollect, Nuvei and Wompi

- eCollect payment flow and Nuvei webhook refactor.
- Wompi code consolidation and municipality setup; dependency updates.

## [0.1.7] - 2024-10-24

feat: liquidation helper, IGAC updates, legal notifications and PSE

- Liquidation moved into a helper; interest discounts for bomberil and ambiental.
- IGAC updates and resolutions, cancelled predios, barcode parameter.
- Notificaciones juridicas, PSE and Wompi hooks, late-interest fixes.

## [0.1.6] - 2024-04-25

feat(facturas): bulk invoices and prescripciones

- Factura masiva migration, jobs and bulk PDF with resolution.
- Prescripciones import and handling.

## [0.1.5] - 2024-03-06

feat(paz-y-salvo): clearance certificates

- Paz y salvo documents, PDF layout and counts.
- Timezone fix in factura predial; Wompi for public services.

## [0.1.4] - 2024-02-03

feat(ica): industria y comercio views, Wompi widget, Telescope and Pulse

- Industria y comercio views with stepper pagination.
- Wompi payment widget.
- Laravel Telescope and Pulse setup.

## [0.1.3] - 2024-01-31

feat(liquidation): predial liquidation, discounts, interest imports and responsive polish

- Norma predial logic in the liquidation helper; discount and interest handling.
- Interest and predio imports, estatutos editing, queue and job fixes.
- Representante inscription form and responsive layout fixes.

## [0.1.2] - 2024-01-22

feat(portal): public portal, municipality info and PDF dependencies

- Home page and property search modal.
- Login and registration modals.
- Municipality information, interest jobs and PDF dependencies.

## [0.1.1] - 2023-12-29

feat(predios): predio models, IGAC file import pipeline and SPA base

- Predio models with normalized tables.
- IGAC file parser running as a background job, TransferPredios and an IGAC pipeline test.
- Initial single-page app pages and requests.

## [0.1.0] - 2023-08-18

chore: initial Laravel + Inertia/Vue scaffold

- Laravel application skeleton with Inertia and Vue.


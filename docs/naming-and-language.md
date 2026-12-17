# Naming and Language

AMS 0.2 uses naming as an architectural tool. The 0.1 codebase mixed Spanish
business terms, English framework conventions, and generic Laravel placement.
The refactor intentionally moves new code toward English domain names and
portal-specific namespaces.

## Project Name

Use `AMS` as the product name.

Expanded form:

- Accounting Management System.

Historical name:

- Financiero AMS.

Use the historical name only when referring to old code, legacy config, old
service names, or old deployment/database artifacts that still contain that
word. New product documentation and new code should use AMS unless a file is
explicitly preserving compatibility.

## Portal Names

AMS is split into the central Admin console and two portals that every
entity with an AMS tenant can serve. Use these names exactly:

| Name | Who uses it | Code | URLs |
|------|-------------|------|------|
| `Admin` | IDEAL.10 platform operators | `app/Models`, `app/Http` (no `app/Admin`) | `/admin` on the central domain |
| `Office` | an entity's staff, with roles set by the entity admin | `App\Office`, `routes/office`, `resources/js/office` | `/office` on the tenant domain |
| `Counter` | citizens looking up their invoices and accounts | `App\Counter`, `routes/counter`, `resources/js/counter` | prefix-less on the tenant domain |
| `Shared` | frontend code used by more than one of the above | `resources/js/shared` | — |

An **entity** (`App\Models\Entity`) is the organization served: a township
or one of its dependencies. A **tenant** is the AMS database that backs an
entity; the portals exist only for an active entity with a tenant and the
portal's switch on (`App\Enums\Portal`).

Call Office and Counter "portals", not "subapps". Keep the English names in
Spanish prose; describe them on first use ("el portal Office, de los
funcionarios").

Do not use:

- `Private` or `Public` for new code; they are the v0.1 names of Office and
  Counter (see `docs/refactor-changelog.md`). The only surviving uses are the
  legacy `/private/api/v1` ecollect webhook alias and the migrations that
  rename old tables, guards and morph types;
- Central as the code namespace for new Admin work;
- Organization as the primary name for new Office work;
- Financiero as the tenant staff namespace;
- Tenant as a user-facing portal name.

`Tenant` remains a domain/infrastructure concept for the AMS database behind
an entity.

Polymorphic `*_type` columns store morph-map aliases (`office_user`,
`counter_user`, `admin_user`, `entity`, ...) registered in
`AppServiceProvider::morphMap()`, never class names. Add an alias there for
every new model that can be a morph target. Strings that embed the type, such
as the treasury ledger's idempotency keys and event streams, are built from
`getMorphClass()` too, and code that turns a stored type back into a class uses
`Model::getActualClassNameForMorph()`.

## Module Names

Use `Treasury` for the treasury module.

The old module name was `Tesoreria`. New classes, paths, routes, and components
should use `Treasury`.

Use `HumanResources` for the refactored human resources module. The old
`GestionHumana` name can remain in unmigrated code, but do not use it for new
0.2 placement unless the surrounding module has not been migrated yet.

## Domain Names

New domain names should be explicit and boring.

Preferred property-tax names. Models namespaced under
`App\Office\Models\Treasury\PropertyTax` use short, unprefixed class names —
the namespace itself carries the `PropertyTax` context, so the class is
`Invoice`, not `PropertyTaxInvoice`. Models directly under
`App\Office\Models\Treasury` (no `PropertyTax` sub-namespace) keep an
explicit prefix where needed to stay unambiguous:

- `Property`;
- `PropertyRecord`;
- `PropertyOwner`;
- `PropertyType`;
- `Statute` (`Treasury\PropertyTax\Statute`);
- `Concept`;
- `ConceptRate`;
- `ConceptRateFilter`;
- `ConceptCap`;
- `EconomicDestination`;
- `IncentiveDiscount`;
- `InterestDiscount`;
- `InterestRate` (`Treasury\InterestRate`, not under `PropertyTax`);
- `FiscalUnit`;
- `FiscalUnitRange`;
- `FiscalUnitValue`;
- `Assessment`;
- `AssessmentDetail`;
- `Invoice`;
- `AccountStatement`;
- `ClearanceCertificate`;
- `Forgiveness` (prescripción);
- `Exemption` (exoneración and exento, told apart by `ExemptionKind`);
- `Agreement`, `AgreementInstallment`, `AgreementPayment`;
- `AuthorizedInvoice`;
- `PaymentReceipt`;
- `PersuasiveInvoice`, `PersuasiveInvoiceGeneration`;
- `ElectronicPayment` (`Treasury\ElectronicPayment`, not under `PropertyTax`);
- `ElectronicPaymentSetting`;
- `PropertyDataImportResult`;
- `PropertyDataImportResultDetail`.

Frontend TypeScript types are a partial exception — they keep the
`PropertyTax` prefix even for these namespace-qualified backend models (e.g.
`resources/js/office/types/treasury/PropertyTaxAssessment.ts` mirrors backend
`Assessment`), since the frontend types folder isn't namespaced the same way.
Don't infer the backend class name from the frontend type name or vice versa.

Non-model classes stay prefixed regardless of namespace when they name a
domain-wide workflow rather than a document/setting: services
(`PropertyTaxCalculationService`, `PropertyTaxDocumentGenerationService`,
`PropertyTaxDueDateResolver`, `PropertyTaxBarcodeService`), the top-level
calculator (`PropertyTaxCalculator`, as distinct from the unprefixed
`FiscalYearAssessmentCalculator`/`AssessmentDetailCalculator` it composes),
and enums (`RateSettingType`, `ConceptRateFilterType`, `ConceptCapType` — these
are unprefixed too, matching the model convention, not the service one).

`PropertyTaxPaymentTransaction` and `PropertyTaxEconomicDestinationCode` have
been retired during the property-tax refactor. Use `ElectronicPayment` for
new payment transactions and fold economic-destination code data into
`EconomicDestination`.

Avoid overloaded generic names:

- `Record` without context;
- `Detail` without parent context;
- `Document` when the document has a known domain type;
- `Process` as a model name;
- `Data` as a model suffix unless it really stores imported/raw data.

## Class Naming

Use Laravel conventions:

- models are singular nouns: `Assessment` (`Treasury\PropertyTax\Assessment`);
- controllers end in `Controller`: `PropertyController`;
- jobs use imperative or event/process names: `GenerateFacturaMasiva` currently
  exists, but new jobs should prefer English domain names where practical;
- services use the workflow name: `PropertyTaxCalculationService`;
- calculators use the domain level they calculate:
  `PropertyTaxCalculator`, `FiscalYearAssessmentCalculator`,
  `AssessmentDetailCalculator`;
- policies end in `Policy`;
- form requests describe the action:
  `StoreTenantRequest`, `UpdateTenantRequest`;
- enums describe the value set: `RateSettingType`, `ConceptRateFilterType`,
  `ConceptCapType` (unprefixed, matching the model convention above).

For new code, keep namespaces aligned with the path.

Good:

```php
namespace App\Office\Services\Treasury;
```

Bad:

```php
namespace App\Http\Controllers\Tesoreria;
```

## Route Naming

Route names should indicate portal, module, and resource.

Preferred patterns:

- `admin.tenants.index`;
- `office.treasury.properties.index`;
- `office.treasury.properties.show`;
- `office.treasury.property_tax_settings.interest_rates.index`;
- `counter.property-tax.index`;
- `counter.property-tax.show`.

Use plural resource names where Laravel resource routing expects them.

Use kebab case in public URL segments when the URL is user-facing and English:

- `/predial` is currently public product language and acceptable;
- `/property-tax` may be used later if product language changes;
- internal route names can still use `property-tax` where already established.

Use snake case for route groups where existing internal code expects it:

- `property_tax`;
- `account_statements`;
- `interest_rates`.

Do not mix Spanish and English in the same new route name unless it is
intentionally preserving a public URL.

## Database Naming

Current schemas contain both old and new names. For new 0.2 tables, prefer
English plural table names:

- `properties`;
- `property_records`;
- `property_owners`;
- `property_tax_assessments`;
- `property_tax_assessment_details`;
- `property_tax_concepts`.

Columns should be explicit:

- `fiscal_year`;
- `appraisal_value`;
- `registration_number`;
- `cadastral_code`;
- `economic_destination_code_id`;
- `incentive_discount_id`;
- `interest_discount_id`;
- `days_of_delay`.

Use `_id` suffixes for foreign keys and keep the referenced concept visible.

For identity-document data, use the `identification_type`/`identification_number`
column pair, with `identification_type` cast to `App\Enums\IdType`. This is the
standard replacement for legacy `documento`-style columns. Precedents:
`PropertyOwner` (`app/Office/Models/Treasury/PropertyOwner.php`) and
`OfficeUser` (`app/Office/Models/OfficeUser.php`, mirroring financiero's
`usuarios.cc_usu`). Use `IdType::BLANK` when only a bare number is known with
no real document type (e.g. syncing from a legacy source that doesn't track
one).

Avoid ambiguous old names in new tables:

- `valor`;
- `vigencia`;
- `codigo`;
- `documento`;
- `nombre`.

Use those only when the legal or source-data name is necessary, and consider a
clearer translated column or transformer.

## Frontend Naming

Vue page files follow Inertia resource conventions:

- `Index.vue`;
- `Create.vue`;
- `Edit.vue`;
- `Show.vue`.

Reusable components should be named after their UI role or domain role:

- `Table.vue`;
- `ActionButtons.vue`;
- `PropertyComponent.vue`;
- `AssessmentDetail.vue`.

Types should mirror backend domain names:

- `Property.ts`;
- `PropertyRecord.ts`;
- `PropertyTaxAssessment.ts`;
- `Tenant.ts`.

Avoid importing from another portal:

- Counter should not import from Office;
- Office should not import from Counter;
- Admin should not import from Counter or Office;
- all three can import from Shared when the shared code is neutral.

## Legacy Naming Rule

When touching old code, do not rename everything just because a file is open.
Rename as part of an intentional migration boundary.

Acceptable:

- keep a legacy controller temporarily while its route/page is still legacy,
  then delete it once the 0.2 replacement exists (as `PrescripcionController`
  was once `Forgiveness` settled its years).

Not acceptable:

- create a new 0.2 feature under a legacy Spanish folder because that folder
  already exists;
- add a new English service that returns arrays shaped like old
  `Liquidacion::toArray()` unless compatibility requires it.

## User-Facing Spanish

The codebase can use English internally while the UI remains Spanish. Many
public and staff-facing labels are naturally Spanish because the users and
legal domain are Spanish-speaking.

Internal code:

- `ClearanceCertificate`.

UI text:

- `Paz y Salvo`.

Internal code:

- `Assessment`.

UI text:

- `Liquidacion`, if that is what users expect.

Do not force literal English into user-facing Spanish UI.

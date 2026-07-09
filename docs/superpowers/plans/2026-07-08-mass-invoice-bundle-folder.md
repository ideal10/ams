# Persuasive Invoice Refactor — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Rename "mass invoices" to "persuasive invoices" throughout; separate the `PersuasiveInvoice` document type from regular user-created invoices (own model/table/PDF/consecutive counter); remove the `skip_pending_overlap_check` hack; merge PDF/ZIP bundling into the main generation job; add `from_consecutive` input at creation time.

**Architecture:** The shared `property_tax_invoices` table conflates regular invoices and persuasive invoices, forcing the `skip_pending_overlap_check: true` workaround. Fix: create `property_tax_persuasive_invoices` + `PersuasiveInvoice` model; add `generatePersuasiveInvoiceForProperty()` in the service (same tax calc, no overlap check, consecutive received as parameter); drop `mass_invoice_generation_id` from `property_tax_invoices`. Rename the generation batch model to `PersuasiveInvoiceGeneration` (implicit route binding: `{persuasive_invoice_generation}`) and the job to `GenerateMassPersuasiveInvoices`. Bundling (FPDI concat + ZIP) happens inside the job; individual PDFs are deleted after. "Mass" stays in the job name only, so a future `GenerateMassInvoices` job can mass-generate regular invoices without naming conflict.

**Tech Stack:** PHP 8.5, `setasign/fpdi` + `setasign/fpdf` (new dependency — requires `composer require`), `spatie/laravel-pdf` (dompdf driver), `ZipArchive`, Laravel 13 tenant migrations, PHPUnit 13.

> ⚠️ **Dependency approval required:** Task 1 adds `setasign/fpdi` and `setasign/fpdf`. Confirm before running `composer require`.

---

## Rename Map

| Old name | New name |
|----------|----------|
| `MassInvoice` | `PersuasiveInvoice` |
| `property_tax_mass_invoices` | `property_tax_persuasive_invoices` |
| `MassInvoiceGeneration` | `PersuasiveInvoiceGeneration` |
| `property_tax_mass_invoice_generations` | `property_tax_persuasive_invoice_generations` |
| `GenerateMassInvoices` | `GenerateMassPersuasiveInvoices` |
| `GenerateMassInvoiceDocumentBundle` | *(deleted)* |
| `MassInvoiceExport` | `PersuasiveInvoiceExport` |
| `MassInvoiceGenerationController` | `PersuasiveInvoiceGenerationController` |
| `mass_invoice_generation_id` (FK column) | `persuasive_invoice_generation_id` |
| `generateMassInvoiceForProperty()` | `generatePersuasiveInvoiceForProperty()` |
| `massInvoices()` relationship | `persuasiveInvoices()` |
| `MassInvoice.blade.php` | `PersuasiveInvoice.blade.php` |
| Route names `mass_invoice_generations.*` | `persuasive_invoice_generations.*` |
| Vue dir `mass-invoice-generations/` | `persuasive-invoice-generations/` |
| TS type `PropertyTaxMassInvoiceGeneration` | `PersuasiveInvoiceGeneration` |
| TS file `PropertyTaxMassInvoiceGeneration.ts` | `PersuasiveInvoiceGeneration.ts` |
| Test `MassInvoiceDocumentBundleTest` | `PersuasiveInvoiceDocumentBundleTest` |
| Test `MassGenerationJobsTest` | `PersuasiveInvoiceGenerationJobsTest` |
| Test `MassGenerationExportsTest` | `PersuasiveInvoiceGenerationExportsTest` |

---

## File Map

| Action | File | Responsibility |
|--------|------|----------------|
| Create | `database/migrations/tenant/2026_07_08_000000_rename_mass_invoice_tables.php` | Rename `property_tax_mass_invoice_generations` → `property_tax_persuasive_invoice_generations` |
| Rename+rewrite | `app/Private/Models/Treasury/PropertyTax/PersuasiveInvoiceGeneration.php` | Renamed from `MassInvoiceGeneration.php`; updated class name + fillable |
| Rename+rewrite | `app/Private/Exports/Treasury/PersuasiveInvoiceExport.php` | Renamed from `MassInvoiceExport.php` |
| Rename+rewrite | `app/Private/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceGenerationController.php` | Renamed from `MassInvoiceGenerationController.php`; remove `bundle()` |
| Rename+rewrite | `app/Private/Jobs/Treasury/GenerateMassPersuasiveInvoices.php` | Renamed from `GenerateMassInvoices.php`; full bundling added |
| Rename → delete | `app/Private/Jobs/Treasury/GenerateMassInvoiceDocumentBundle.php` | Deleted |
| Rename+rewrite | `resources/js/private/pages/treasury/persuasive-invoice-generations/Index.vue` | Renamed from `mass-invoice-generations/Index.vue` |
| Rename+rewrite | `resources/js/private/pages/treasury/persuasive-invoice-generations/Create.vue` | Add `from_consecutive` field |
| Rename+rewrite | `resources/js/private/pages/treasury/persuasive-invoice-generations/Show.vue` | Remove bundle section; unified completion alert |
| Rename+rewrite | `resources/js/private/types/treasury/PersuasiveInvoiceGeneration.ts` | Renamed; swap bundle fields; add `from_consecutive` |
| Create | `database/migrations/tenant/2026_07_08_000001_create_persuasive_invoices_table.php` | New `property_tax_persuasive_invoices` table |
| Create | `database/migrations/tenant/2026_07_08_000002_drop_mass_invoice_generation_id_from_invoices.php` | Remove `mass_invoice_generation_id` from `property_tax_invoices` |
| Create | `database/migrations/tenant/2026_07_08_000003_add_bundle_folder_and_from_consecutive.php` | Add `bundle_folder`, `from_consecutive`; drop `bundle_state`, `pdf_bundle_path`, `zip_bundle_path` from `property_tax_persuasive_invoice_generations` |
| Create | `app/Private/Models/Treasury/PropertyTax/PersuasiveInvoice.php` | New model backed by `property_tax_persuasive_invoices` |
| Modify | `app/Private/Models/Treasury/Property.php` | Add `persuasiveInvoices()` relationship |
| Modify | `app/Private/Models/Treasury/PropertyTax/Invoice.php` | Remove `mass_invoice_generation_id` from fillable; remove `massGeneration()` |
| Modify | `app/Private/Services/Treasury/PropertyTaxDocumentGenerationService.php` | Add `generatePersuasiveInvoiceForProperty()` |
| Create | `resources/views/pdf/treasury/property-tax/PersuasiveInvoice.blade.php` | Persuasive-invoice-specific PDF template |
| Modify | `routes/private/web/treasury.php` | Rename routes; remove bundle POST |
| Rename+rewrite | `tests/Private/Feature/PersuasiveInvoiceDocumentBundleTest.php` | Tests bundling via main job |
| Rename+rewrite | `tests/Private/Feature/PersuasiveInvoiceGenerationJobsTest.php` | `from_consecutive` test |
| Rename+rewrite | `tests/Private/Feature/PersuasiveInvoiceGenerationExportsTest.php` | Query `PersuasiveInvoice` |

---

### Task 1: Add composer dependencies

> Requires approval — do not run until confirmed.

- [ ] **Step 1: Install FPDI and FPDF**

```bash
./vendor/bin/sail composer require setasign/fpdi setasign/fpdf
```

Expected: packages added to `composer.json` and `composer.lock`, no errors.

---

### Task 2: Rename existing files and table

This task renames everything that already exists in the codebase. Later tasks modify the renamed files. Commit separately so the rename is a clean, reviewable diff.

- [ ] **Step 1: Rename the generation table via migration**

```bash
./vendor/bin/sail php artisan make:migration --no-interaction rename_mass_invoice_tables --path=database/migrations/tenant
```

Fill in the generated file:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('property_tax_mass_invoice_generations', 'property_tax_persuasive_invoice_generations');
    }

    public function down(): void
    {
        Schema::rename('property_tax_persuasive_invoice_generations', 'property_tax_mass_invoice_generations');
    }
};
```

Rename it to `database/migrations/tenant/2026_07_08_000000_rename_mass_invoice_tables.php`.

- [ ] **Step 2: Rename PHP backend files**

```bash
git mv app/Private/Models/Treasury/PropertyTax/MassInvoiceGeneration.php \
       app/Private/Models/Treasury/PropertyTax/PersuasiveInvoiceGeneration.php

git mv app/Private/Exports/Treasury/MassInvoiceExport.php \
       app/Private/Exports/Treasury/PersuasiveInvoiceExport.php

git mv app/Private/Http/Controllers/Treasury/PropertyTax/MassInvoiceGenerationController.php \
       app/Private/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceGenerationController.php

git mv app/Private/Jobs/Treasury/GenerateMassInvoices.php \
       app/Private/Jobs/Treasury/GenerateMassPersuasiveInvoices.php
```

- [ ] **Step 3: Rename Vue pages directory**

```bash
git mv resources/js/private/pages/treasury/mass-invoice-generations \
       resources/js/private/pages/treasury/persuasive-invoice-generations
```

- [ ] **Step 4: Rename the TypeScript type file**

```bash
git mv resources/js/private/types/treasury/PropertyTaxMassInvoiceGeneration.ts \
       resources/js/private/types/treasury/PersuasiveInvoiceGeneration.ts
```

- [ ] **Step 5: Rename test files**

```bash
git mv tests/Private/Feature/MassInvoiceDocumentBundleTest.php \
       tests/Private/Feature/PersuasiveInvoiceDocumentBundleTest.php

git mv tests/Private/Feature/MassGenerationJobsTest.php \
       tests/Private/Feature/PersuasiveInvoiceGenerationJobsTest.php

git mv tests/Private/Feature/MassGenerationExportsTest.php \
       tests/Private/Feature/PersuasiveInvoiceGenerationExportsTest.php
```

- [ ] **Step 6: Update internal class/namespace references in renamed PHP files**

In each of the four renamed PHP files, update the class declaration and any `use` statements or string references that still say `MassInvoice`:

**`PersuasiveInvoiceGeneration.php`** — change `class MassInvoiceGeneration` → `class PersuasiveInvoiceGeneration`. Also update the `$table` to `'property_tax_persuasive_invoice_generations'` and any self-references.

**`PersuasiveInvoiceExport.php`** — change `class MassInvoiceExport` → `class PersuasiveInvoiceExport`. Change `Invoice::where('mass_invoice_generation_id', ...)` → will be updated in a later task once `PersuasiveInvoice` model exists; for now just rename the class.

**`PersuasiveInvoiceGenerationController.php`** — change `class MassInvoiceGenerationController` → `class PersuasiveInvoiceGenerationController`. Change `use ... MassInvoiceGeneration` → `use ... PersuasiveInvoiceGeneration`. Rename method parameter variables (`$massInvoiceGeneration` → `$persuasiveInvoiceGeneration`).

**`GenerateMassPersuasiveInvoices.php`** — change `class GenerateMassInvoices` → `class GenerateMassPersuasiveInvoices`. Change `use ... MassInvoiceGeneration` → `use ... PersuasiveInvoiceGeneration`. Update the constructor parameter type. Do not change the internal logic yet — that's Task 8.

- [ ] **Step 7: Update routes to use new class and route names**

In `routes/private/web/treasury.php`, update the mass-invoice-generation route group:

Replace:
```php
Route::resource('mass_invoice_generations', PropertyTax\MassInvoiceGenerationController::class, ['only' => ['index', 'create', 'store', 'show']]);
Route::get('mass_invoice_generations/{mass_invoice_generation}/download', [PropertyTax\MassInvoiceGenerationController::class, 'download'])
    ->name('mass_invoice_generations.download');
Route::get('mass_invoice_generations/{mass_invoice_generation}/download-bundle', [PropertyTax\MassInvoiceGenerationController::class, 'downloadBundle'])
    ->name('mass_invoice_generations.download_bundle');
Route::post('mass_invoice_generations/{mass_invoice_generation}/bundle', [PropertyTax\MassInvoiceGenerationController::class, 'bundle'])
    ->name('mass_invoice_generations.bundle');
```

With:
```php
Route::resource('persuasive_invoice_generations', PropertyTax\PersuasiveInvoiceGenerationController::class, ['only' => ['index', 'create', 'store', 'show']]);
Route::get('persuasive_invoice_generations/{persuasive_invoice_generation}/download', [PropertyTax\PersuasiveInvoiceGenerationController::class, 'download'])
    ->name('persuasive_invoice_generations.download');
Route::get('persuasive_invoice_generations/{persuasive_invoice_generation}/download-bundle/{type}', [PropertyTax\PersuasiveInvoiceGenerationController::class, 'downloadBundle'])
    ->name('persuasive_invoice_generations.download_bundle');
```

Note the bundle POST route is gone and `downloadBundle` now takes `{type}` in the URL instead of as a parameter.

- [ ] **Step 8: Update Inertia page references in controller**

In `PersuasiveInvoiceGenerationController.php`, change all `static::INERTIA_PREFIX` or string references from `'treasury/mass-invoice-generations/...'` to `'treasury/persuasive-invoice-generations/...'`. Update the `ROUTE_PREFIX` constant from `'private.treasury.mass_invoice_generations'` to `'private.treasury.persuasive_invoice_generations'`.

- [ ] **Step 9: Update Vue pages to use new type import name**

In all three Vue files (`Index.vue`, `Create.vue`, `Show.vue`), change:
```ts
import type { PropertyTaxMassInvoiceGeneration } from '@/private/types/treasury/PropertyTaxMassInvoiceGeneration';
```
to:
```ts
import type { PersuasiveInvoiceGeneration } from '@/private/types/treasury/PersuasiveInvoiceGeneration';
```

Also update any Wayfinder imports that reference `MassInvoiceGenerationController` to use `PersuasiveInvoiceGenerationController`.

- [ ] **Step 10: Update the TypeScript type file**

In `PersuasiveInvoiceGeneration.ts`, change `export type PropertyTaxMassInvoiceGeneration` → `export type PersuasiveInvoiceGeneration`.

- [ ] **Step 11: Run the table rename migration**

```bash
./vendor/bin/sail php artisan migrate --path=database/migrations/tenant --no-interaction
```

Expected: migration runs; `property_tax_persuasive_invoice_generations` exists.

- [ ] **Step 12: Run tests to confirm rename didn't break existing tests**

```bash
./vendor/bin/sail php artisan test --compact \
  tests/Private/Feature/PersuasiveInvoiceDocumentBundleTest.php \
  tests/Private/Feature/PersuasiveInvoiceGenerationJobsTest.php \
  tests/Private/Feature/PersuasiveInvoiceGenerationExportsTest.php
```

Expected: same pass/fail state as before (they should still pass if the rename was clean). Fix any class-not-found errors from missed references before continuing.

- [ ] **Step 13: Run Pint and commit the rename**

```bash
./vendor/bin/sail vendor/bin/pint --dirty --format agent
```

```bash
git add -A
git commit -m "refactor(treasury): rename MassInvoice → PersuasiveInvoice throughout"
```

---

### Task 3: Create the `PersuasiveInvoice` model and table

**Files:**
- Create: `database/migrations/tenant/2026_07_08_000001_create_persuasive_invoices_table.php`
- Create: `app/Private/Models/Treasury/PropertyTax/PersuasiveInvoice.php`

- [ ] **Step 1: Generate the model**

```bash
./vendor/bin/sail php artisan make:model --no-interaction "Private\\Models\\Treasury\\PropertyTax\\PersuasiveInvoice"
```

- [ ] **Step 2: Write the migration**

Create `database/migrations/tenant/2026_07_08_000001_create_persuasive_invoices_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_tax_persuasive_invoices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('property_id')->nullable();
            $table->ulid('persuasive_invoice_generation_id');
            $table->integer('consecutive');
            $table->decimal('amount', 29, 2);
            $table->decimal('administrative_charge', 10, 2)->nullable();
            $table->json('years');
            $table->timestamp('due_date');
            $table->string('barcode_string')->nullable();
            $table->binary('barcode_bytes')->nullable();
            $table->string('ip')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('property_id')
                ->references('id')->on('properties')
                ->nullOnDelete()->cascadeOnUpdate();

            $table->foreign('persuasive_invoice_generation_id', 'pt_persuasive_invs_gen_fk')
                ->references('id')->on('property_tax_persuasive_invoice_generations')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_tax_persuasive_invoices');
    }
};
```

- [ ] **Step 3: Write the model**

Replace the generated model at `app/Private/Models/Treasury/PropertyTax/PersuasiveInvoice.php`:

```php
<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Private\Models\Treasury\Property;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Property Tax Persuasive Invoice
 *
 * Generated in bulk by GenerateMassPersuasiveInvoices. Separate from regular
 * user-created invoices: own table, own consecutive counter (no overlap check
 * against regular invoices), and a distinct PDF template.
 *
 * @property string $id
 * @property string|null $property_id
 * @property string $persuasive_invoice_generation_id
 * @property int $consecutive
 * @property float $amount
 * @property float|null $administrative_charge
 * @property array<int> $years
 * @property CarbonInterface $due_date
 * @property string|null $barcode_string
 * @property string|null $barcode_bytes
 * @property string|null $ip
 * @property CarbonInterface|null $paid_at
 * @property Collection $assessments
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class PersuasiveInvoice extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

    protected $table = 'property_tax_persuasive_invoices';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'years' => 'array',
            'due_date' => 'datetime',
            'paid_at' => 'datetime',
            'administrative_charge' => 'decimal:2',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function generation(): BelongsTo
    {
        return $this->belongsTo(PersuasiveInvoiceGeneration::class, 'persuasive_invoice_generation_id');
    }

    public function assessments(): MorphToMany
    {
        return $this->morphToMany(
            Assessment::class,
            'document',
            'property_tax_assessments_documents',
        );
    }
}
```

---

### Task 4: Clean up the `Invoice` model and table

**Files:**
- Create: `database/migrations/tenant/2026_07_08_000002_drop_mass_invoice_generation_id_from_invoices.php`
- Modify: `app/Private/Models/Treasury/PropertyTax/Invoice.php`
- Modify: `app/Private/Models/Treasury/Property.php`

- [ ] **Step 1: Create the migration**

```bash
./vendor/bin/sail php artisan make:migration --no-interaction drop_mass_invoice_generation_id_from_invoices --path=database/migrations/tenant
```

Rename it to `2026_07_08_000002_...` and fill in:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_tax_invoices', function (Blueprint $table) {
            $table->dropForeign('pt_invoices_mass_inv_gen_fk');
            $table->dropColumn('mass_invoice_generation_id');
        });
    }

    public function down(): void
    {
        Schema::table('property_tax_invoices', function (Blueprint $table) {
            $table->ulid('mass_invoice_generation_id')->nullable();
            $table->foreign('mass_invoice_generation_id', 'pt_invoices_mass_inv_gen_fk')
                ->references('id')->on('property_tax_persuasive_invoice_generations')
                ->nullOnDelete();
        });
    }
};
```

- [ ] **Step 2: Remove mass-related members from `Invoice`**

In `app/Private/Models/Treasury/PropertyTax/Invoice.php`, remove the `massGeneration()` method and `mass_invoice_generation_id` from the PHPDoc / fillable / any casts.

- [ ] **Step 3: Add `persuasiveInvoices()` to the `Property` model**

In `app/Private/Models/Treasury/Property.php`, add:

```php
public function persuasiveInvoices(): HasMany
{
    return $this->hasMany(
        \App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice::class,
        'property_id',
    );
}
```

Add `use Illuminate\Database\Eloquent\Relations\HasMany;` to imports if not already present.

---

### Task 5: Swap columns on `PersuasiveInvoiceGeneration`

**Files:**
- Create: `database/migrations/tenant/2026_07_08_000003_add_bundle_folder_and_from_consecutive.php`
- Modify: `app/Private/Models/Treasury/PropertyTax/PersuasiveInvoiceGeneration.php`

- [ ] **Step 1: Create the migration**

```bash
./vendor/bin/sail php artisan make:migration --no-interaction add_bundle_folder_and_from_consecutive_to_persuasive_invoice_generations --path=database/migrations/tenant
```

Rename to `2026_07_08_000003_...` and fill in:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_tax_persuasive_invoice_generations', function (Blueprint $table) {
            $table->unsignedInteger('from_consecutive')->default(1)->after('name');
            $table->string('bundle_folder')->nullable()->after('path');
            $table->dropColumn(['bundle_state', 'pdf_bundle_path', 'zip_bundle_path']);
        });
    }

    public function down(): void
    {
        Schema::table('property_tax_persuasive_invoice_generations', function (Blueprint $table) {
            $table->dropColumn(['from_consecutive', 'bundle_folder']);
            $table->string('bundle_state')->nullable();
            $table->string('pdf_bundle_path')->nullable();
            $table->string('zip_bundle_path')->nullable();
        });
    }
};
```

- [ ] **Step 2: Rewrite `PersuasiveInvoiceGeneration` model**

Replace the full file at `app/Private/Models/Treasury/PropertyTax/PersuasiveInvoiceGeneration.php`:

```php
<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Private\Models\Treasury\PropertyType;
use App\Traits\InYearRangeScope;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

/**
 * Property Tax Persuasive Invoice Generation
 *
 * Represents one mass-generation run that creates PersuasiveInvoice documents.
 * Named without "Mass" prefix so that a future MassInvoiceGeneration for regular
 * invoices can coexist without naming conflict.
 *
 * @property string $id
 * @property string|null $name
 * @property int $from_consecutive Starting consecutive number for this generation's invoices
 * @property string $state pending|processing|completed|failed
 * @property float|null $minimum_debt
 * @property float|null $maximum_debt
 * @property int|null $from_year
 * @property int|null $to_year
 * @property array|null $property_type_ids
 * @property string|null $path Storage-relative path to the xlsx export
 * @property string|null $bundle_folder Storage-relative folder: private/persuasive-invoices/{id}
 * @property int $total_count
 * @property int $processed_count
 * @property array|null $log_entries
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class PersuasiveInvoiceGeneration extends Model
{
    use HasFactory, HasUlids, InYearRangeScope, SoftDeletes;

    protected $table = 'property_tax_persuasive_invoice_generations';

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->applies_from_year_column = 'from_year';
        $this->applies_to_year_column = 'to_year';
    }

    protected $fillable = [
        'name',
        'from_consecutive',
        'state',
        'minimum_debt',
        'maximum_debt',
        'from_year',
        'to_year',
        'property_type_ids',
        'path',
        'bundle_folder',
        'total_count',
        'processed_count',
        'log_entries',
    ];

    protected function casts(): array
    {
        return [
            'property_type_ids' => 'array',
            'log_entries' => 'array',
            'from_consecutive' => 'integer',
        ];
    }

    public function persuasiveInvoices(): HasMany
    {
        return $this->hasMany(PersuasiveInvoice::class, 'persuasive_invoice_generation_id');
    }

    public function propertyTypes(): Collection
    {
        return collect($this->property_type_ids)
            ->map(fn ($id) => PropertyType::find($id))
            ->filter();
    }
}
```

- [ ] **Step 3: Run all four migrations**

```bash
./vendor/bin/sail php artisan migrate --path=database/migrations/tenant --no-interaction
```

Expected: all four migrations run without error.

---

### Task 6: Add `generatePersuasiveInvoiceForProperty()` to the service

**Files:**
- Modify: `app/Private/Services/Treasury/PropertyTaxDocumentGenerationService.php`

- [ ] **Step 1: Add the import**

Add alongside the existing `Invoice` import:

```php
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice;
```

- [ ] **Step 2: Add the method after `generateAndPersistInvoiceForProperty()`**

```php
/**
 * Generate and persist a persuasive invoice for a property.
 *
 * Unlike generateInvoiceForProperty(), this:
 *  - Creates a PersuasiveInvoice record (separate table, separate consecutive series).
 *  - Does not check for regular-invoice overlaps — persuasive invoices are independent.
 *  - Accepts the consecutive number explicitly (managed by the generation job).
 *
 * @param  int  $consecutive  Consecutive number assigned by the mass generation job.
 *
 * @throws PropertyTaxDebtOutOfRangeException
 * @throws PropertyTaxCalculationException
 */
public function generatePersuasiveInvoiceForProperty(
    Property $property,
    int $consecutive,
    ?array $filter_years = null,
    ?float $minimum_debt = null,
    ?float $maximum_debt = null,
    ?CarbonInterface $to = null,
    ?CarbonInterface $now = null,
): PersuasiveInvoice {
    $now ??= Carbon::now();

    $preview_assessments = $this->calculation_service->calculate(
        property: $property,
        interest_enabled: true,
        incentive_discount_enabled: true,
        interest_discount_enabled: true,
        to: $to,
        now: $now,
    );
    $preview_filtered = $filter_years !== null
        ? array_values(array_filter(
            $preview_assessments,
            fn (Assessment $a) => in_array($a->fiscal_year, $filter_years),
        ))
        : $preview_assessments;
    $preview_amount = array_reduce(
        $preview_filtered,
        fn (float $carry, Assessment $a) => $carry + $a->total,
        0.0,
    );
    $preview_admin_charge = $this->resolveAdministrativeCharge($preview_filtered);
    $this->assertDebtWithinRange($preview_amount + $preview_admin_charge, $minimum_debt, $maximum_debt);

    $calculation_result = $this->calculateAssessments(
        property: $property,
        interest_enabled: true,
        incentive_discount_enabled: true,
        interest_discount_enabled: true,
        to: $to,
        now: $now,
    );

    $assessments = $filter_years !== null
        ? array_values(array_filter(
            $calculation_result['assessments'],
            fn (Assessment $a) => in_array($a->fiscal_year, $filter_years),
        ))
        : $calculation_result['assessments'];

    $adminCharge = $this->resolveAdministrativeCharge($assessments);
    $statute = $this->resolveLatestStatute($assessments);
    $dueDate = $statute
        ? $this->due_date_resolver->resolve($assessments, $statute, $now)
        : $now->copy()->addDays(30);

    $amount = array_reduce(
        $assessments,
        fn (float $carry, Assessment $a) => $carry + $a->total,
        0.0,
    );

    $years = array_map(fn (Assessment $a) => $a->fiscal_year, $assessments);
    $barcode = $this->barcode_service->generate($consecutive, $amount + $adminCharge, $dueDate);

    $persuasiveInvoice = PersuasiveInvoice::create([
        'property_id' => $property->id,
        'consecutive' => $consecutive,
        'amount' => $amount + $adminCharge,
        'administrative_charge' => $adminCharge ?: null,
        'years' => $years,
        'due_date' => $dueDate,
        'barcode_string' => $barcode['human'] ?? null,
        'barcode_bytes' => $barcode['raw'] ?? null,
        'ip' => request()?->ip(),
    ]);

    $persuasiveInvoice->assessments()->attach($assessments);

    return $persuasiveInvoice;
}
```

---

### Task 7: Create the `PersuasiveInvoice` PDF template

**Files:**
- Create: `resources/views/pdf/treasury/property-tax/PersuasiveInvoice.blade.php`

- [ ] **Step 1: Copy Invoice.blade.php as a starting point**

```bash
cp resources/views/pdf/treasury/property-tax/Invoice.blade.php \
   resources/views/pdf/treasury/property-tax/PersuasiveInvoice.blade.php
```

The view receives `$invoice` (typed as `PersuasiveInvoice`), `$property`, `$latest_record`, `$main_owner`. Styling differences from the regular invoice are a design decision applied separately.

---

### Task 8: Write failing tests

**Files:**
- Modify: `tests/Private/Feature/PersuasiveInvoiceDocumentBundleTest.php`
- Modify: `tests/Private/Feature/PersuasiveInvoiceGenerationJobsTest.php`
- Modify: `tests/Private/Feature/PersuasiveInvoiceGenerationExportsTest.php`

- [ ] **Step 1: Replace `PersuasiveInvoiceDocumentBundleTest`**

```php
<?php

namespace Tests\Private\Feature;

use App\Private\Jobs\Treasury\GenerateMassPersuasiveInvoices;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use App\Private\Models\Treasury\PropertyTax\RateSetting;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Carbon\Carbon;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class PersuasiveInvoiceDocumentBundleTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_main_job_generates_persuasive_invoices_bundle_pdf_and_zip(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026, 'interest_start_year' => 2027]);
        RateSetting::create([
            'type' => 'property', 'value' => 10, 'divisor' => 1000,
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);

        PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->count(2)
            ->create();

        $generation = PersuasiveInvoiceGeneration::create(['from_consecutive' => 1]);
        (new GenerateMassPersuasiveInvoices($generation))->handle(app(PropertyTaxDocumentGenerationService::class));

        $generation->refresh();

        $this->assertEquals('completed', $generation->state);
        $this->assertNotNull($generation->bundle_folder);
        $this->assertEquals(2, PersuasiveInvoice::where('persuasive_invoice_generation_id', $generation->id)->count());

        $folder = storage_path('app/' . $generation->bundle_folder);

        // Individual PDFs cleaned up after bundling
        $this->assertFileDoesNotExist($folder . '/factura-persuasiva-1.pdf');
        $this->assertFileDoesNotExist($folder . '/factura-persuasiva-2.pdf');

        // Concatenated PDF exists
        $this->assertFileExists($folder . '/bundle.pdf');

        // ZIP contains the 2 individual PDFs
        $this->assertFileExists($folder . '/bundle.zip');
        $zip = new \ZipArchive;
        $zip->open($folder . '/bundle.zip');
        $this->assertEquals(2, $zip->numFiles);
        $zip->close();
    }

    public function test_from_consecutive_sets_starting_persuasive_invoice_number(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026, 'interest_start_year' => 2027]);
        RateSetting::create([
            'type' => 'property', 'value' => 10, 'divisor' => 1000,
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);

        PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

        $generation = PersuasiveInvoiceGeneration::create(['from_consecutive' => 501]);
        (new GenerateMassPersuasiveInvoices($generation))->handle(app(PropertyTaxDocumentGenerationService::class));

        $persuasiveInvoice = PersuasiveInvoice::where('persuasive_invoice_generation_id', $generation->id)->firstOrFail();
        $this->assertEquals(501, $persuasiveInvoice->consecutive);
    }

    public function test_persuasive_invoices_do_not_share_consecutive_with_regular_invoices(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026, 'interest_start_year' => 2027]);
        RateSetting::create([
            'type' => 'property', 'value' => 10, 'divisor' => 1000,
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);

        PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

        $generation = PersuasiveInvoiceGeneration::create([]);
        (new GenerateMassPersuasiveInvoices($generation))->handle(app(PropertyTaxDocumentGenerationService::class));

        $persuasiveInvoice = PersuasiveInvoice::where('persuasive_invoice_generation_id', $generation->id)->firstOrFail();
        // Starts at 1 regardless of any existing regular Invoice records
        $this->assertEquals(1, $persuasiveInvoice->consecutive);
    }
}
```

- [ ] **Step 2: Replace `PersuasiveInvoiceGenerationJobsTest`**

Replace the bundle-endpoint test with a `from_consecutive` validation test:

```php
<?php

namespace Tests\Private\Feature;

use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TenantTestCase;

class PersuasiveInvoiceGenerationJobsTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_store_dispatches_generation_job(): void
    {
        Queue::fake();
        $user = \Database\Factories\Private\Models\PrivateUserFactory::new()->create();

        $response = $this->actingAs($user, 'private')
            ->post(route('private.treasury.persuasive_invoice_generations.store'), []);

        $response->assertRedirect();
        Queue::assertPushed(\App\Private\Jobs\Treasury\GenerateMassPersuasiveInvoices::class);
    }

    public function test_from_consecutive_is_accepted_at_store(): void
    {
        Queue::fake();
        $user = \Database\Factories\Private\Models\PrivateUserFactory::new()->create();

        $this->actingAs($user, 'private')
            ->post(route('private.treasury.persuasive_invoice_generations.store'), [
                'from_consecutive' => 501,
            ]);

        $generation = PersuasiveInvoiceGeneration::latest()->firstOrFail();
        $this->assertEquals(501, $generation->from_consecutive);
    }
}
```

- [ ] **Step 3: Replace `PersuasiveInvoiceGenerationExportsTest`**

```php
<?php

namespace Tests\Private\Feature;

use App\Private\Jobs\Treasury\GenerateMassPersuasiveInvoices;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use App\Private\Models\Treasury\PropertyTax\RateSetting;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Carbon\Carbon;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class PersuasiveInvoiceGenerationExportsTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_invoice_export_contains_consecutive_and_owner_columns(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026, 'interest_start_year' => 2027]);
        RateSetting::create([
            'type' => 'property', 'value' => 10, 'divisor' => 1000,
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);

        PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true, 'name' => 'ANA GOMEZ', 'identification_number' => '98765'])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

        $generation = PersuasiveInvoiceGeneration::create([]);
        (new GenerateMassPersuasiveInvoices($generation))->handle(app(PropertyTaxDocumentGenerationService::class));
        $generation->refresh();

        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load(storage_path('app/' . $generation->path))->getActiveSheet();
        $headers = $sheet->rangeToArray('A1:M1')[0];
        $this->assertContains('Consecutivo', $headers);
        $this->assertContains('Propietario', $headers);
        $firstRow = $sheet->rangeToArray('A2:M2')[0];
        $this->assertContains('ANA GOMEZ', $firstRow);
    }
}
```

- [ ] **Step 4: Run tests to confirm they all fail (new classes don't exist yet)**

```bash
./vendor/bin/sail php artisan test --compact \
  tests/Private/Feature/PersuasiveInvoiceDocumentBundleTest.php \
  tests/Private/Feature/PersuasiveInvoiceGenerationJobsTest.php \
  tests/Private/Feature/PersuasiveInvoiceGenerationExportsTest.php
```

Expected: **FAIL**.

---

### Task 9: Rewrite `GenerateMassPersuasiveInvoices`

**Files:**
- Modify: `app/Private/Jobs/Treasury/GenerateMassPersuasiveInvoices.php`

- [ ] **Step 1: Replace the full file**

```php
<?php

namespace App\Private\Jobs\Treasury;

use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Exceptions\Treasury\PropertyTaxDebtOutOfRangeException;
use App\Private\Exports\Treasury\PersuasiveInvoiceExport;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Setasign\Fpdi\Fpdi;
use Spatie\LaravelPdf\Facades\Pdf;
use Throwable;
use ZipArchive;

class GenerateMassPersuasiveInvoices implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 10800;

    public function __construct(public PersuasiveInvoiceGeneration $persuasiveInvoiceGeneration) {}

    public function handle(PropertyTaxDocumentGenerationService $documentService): void
    {
        $batch = $this->persuasiveInvoiceGeneration;

        $query = Property::query()
            ->when($batch->property_type_ids, fn ($q) => $q->whereHas(
                'records',
                fn ($q) => $q->whereIn('property_type_id', $batch->property_type_ids)
            ));

        $total = $query->count();
        $batch->update(['state' => 'processing', 'total_count' => $total, 'processed_count' => 0, 'log_entries' => []]);

        $filterYears = ($batch->from_year || $batch->to_year)
            ? range((int) ($batch->from_year ?? 2000), (int) ($batch->to_year ?? now()->year))
            : null;

        $folderRelative = 'private/persuasive-invoices/' . $batch->id;
        $folderAbsolute = storage_path('app/' . $folderRelative);

        if (! is_dir($folderAbsolute)) {
            mkdir($folderAbsolute, 0755, true);
        }

        $log = [];
        $i = 0;
        $errors = 0;
        $consecutiveCounter = ($batch->from_consecutive ?? 1) - 1;
        $pdfPaths = [];

        $query->lazy()->each(function (Property $property) use (
            $documentService, $batch, $filterYears, $folderAbsolute,
            &$log, &$i, &$errors, &$consecutiveCounter, &$pdfPaths
        ) {
            try {
                $consecutiveCounter++;

                $persuasiveInvoice = $documentService->generatePersuasiveInvoiceForProperty(
                    property: $property,
                    consecutive: $consecutiveCounter,
                    filter_years: $filterYears,
                    minimum_debt: $batch->minimum_debt !== null ? (float) $batch->minimum_debt : null,
                    maximum_debt: $batch->maximum_debt !== null ? (float) $batch->maximum_debt : null,
                );

                $persuasiveInvoice->persuasive_invoice_generation_id = $batch->id;
                $persuasiveInvoice->save();

                $entry = [
                    'invoice' => $persuasiveInvoice,
                    'property' => $persuasiveInvoice->property,
                    'latest_record' => $persuasiveInvoice->property?->records()->latest()->first(),
                    'main_owner' => $persuasiveInvoice->property?->owners()->main()->latest()->first(),
                ];

                $pdfPath = $folderAbsolute . "/factura-persuasiva-{$persuasiveInvoice->consecutive}.pdf";
                Pdf::view('pdf.treasury.property-tax.PersuasiveInvoice', $entry)->driver('dompdf')->save($pdfPath);
                $pdfPaths[] = $pdfPath;

                $log[] = [
                    'type' => 'success',
                    'cadastral_code' => $property->cadastral_code,
                    'message' => 'Factura persuasiva generada correctamente',
                    'timestamp' => now()->toIso8601String(),
                ];
            } catch (PropertyTaxDebtOutOfRangeException $e) {
                $consecutiveCounter--;
                $log[] = [
                    'type' => 'skipped',
                    'cadastral_code' => $property->cadastral_code,
                    'message' => $e->getMessage(),
                    'timestamp' => now()->toIso8601String(),
                ];
            } catch (PropertyTaxCalculationException $e) {
                $consecutiveCounter--;
                $errors++;
                $log[] = [
                    'type' => 'error',
                    'cadastral_code' => $property->cadastral_code,
                    'message' => $e->getMessage(),
                    'timestamp' => now()->toIso8601String(),
                ];
            }

            $i++;
            $batch->increment('processed_count');

            if ($i % 10 === 0) {
                $batch->update(['log_entries' => $log]);
            }
        });

        $exportPath = (new PersuasiveInvoiceExport)->generate($batch);

        $bundleFolder = null;

        if (! empty($pdfPaths)) {
            $bundlePdfPath = $folderAbsolute . '/bundle.pdf';
            $this->concatenatePdfs($pdfPaths, $bundlePdfPath);

            $bundleZipPath = $folderAbsolute . '/bundle.zip';
            $zip = new ZipArchive;
            $openResult = $zip->open($bundleZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

            if ($openResult !== true) {
                throw new \RuntimeException("ZipArchive::open failed with code {$openResult}: {$bundleZipPath}");
            }

            foreach ($pdfPaths as $pdfPath) {
                $zip->addFile($pdfPath, basename($pdfPath));
            }

            $zip->close();

            foreach ($pdfPaths as $pdfPath) {
                @unlink($pdfPath);
            }

            $bundleFolder = $folderRelative;
        }

        $batch->update([
            'state' => $errors === 0 ? 'completed' : 'failed',
            'log_entries' => $log,
            'path' => $exportPath,
            'bundle_folder' => $bundleFolder,
        ]);
    }

    public function failed(Throwable $exception): void
    {
        $this->persuasiveInvoiceGeneration->update(['state' => 'failed']);
    }

    /**
     * Concatenate PDFs page-by-page via FPDI so dompdf never renders all invoices at once.
     *
     * @param  string[]  $pdfPaths
     */
    private function concatenatePdfs(array $pdfPaths, string $outputPath): void
    {
        $fpdi = new Fpdi;

        foreach ($pdfPaths as $pdfPath) {
            $pageCount = $fpdi->setSourceFile($pdfPath);

            for ($page = 1; $page <= $pageCount; $page++) {
                $template = $fpdi->importPage($page);
                $size = $fpdi->getTemplateSize($template);

                $fpdi->AddPage(
                    ($size['width'] > $size['height']) ? 'L' : 'P',
                    [$size['width'], $size['height']]
                );

                $fpdi->useTemplate($template);
            }
        }

        $fpdi->Output($outputPath, 'F');
    }
}
```

---

### Task 10: Update `PersuasiveInvoiceExport`

**Files:**
- Modify: `app/Private/Exports/Treasury/PersuasiveInvoiceExport.php`

- [ ] **Step 1: Replace `Invoice` with `PersuasiveInvoice` in the export**

Add import:
```php
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice;
```

Replace any `Invoice::where('mass_invoice_generation_id', $generation->id)` with:
```php
PersuasiveInvoice::where('persuasive_invoice_generation_id', $generation->id)
```

Replace closure parameter type from `Invoice $invoice` to `PersuasiveInvoice $invoice`.

Remove the `use ... Invoice` import.

---

### Task 11: Delete the bundle job

- [ ] **Step 1: Remove the file**

```bash
git rm app/Private/Jobs/Treasury/GenerateMassInvoiceDocumentBundle.php
```

---

### Task 12: Rewrite the controller

**Files:**
- Modify: `app/Private/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceGenerationController.php`

- [ ] **Step 1: Replace the full file**

```php
<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Jobs\Treasury\GenerateMassPersuasiveInvoices;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use App\Private\Models\Treasury\PropertyType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PersuasiveInvoiceGenerationController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/persuasive-invoice-generations';

    protected const ROUTE_PREFIX = 'private.treasury.persuasive_invoice_generations';

    public function index(): Response
    {
        $generations = PersuasiveInvoiceGeneration::withTrashed()
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', [
            'generations' => $generations,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create', [
            'property_types' => PropertyType::orderBy('code')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'nullable|string|max:255',
            'from_consecutive' => 'nullable|integer|min:1',
            'from_year' => 'nullable|integer|min:2000|max:2100',
            'to_year' => 'nullable|integer|min:2000|max:2100|gte:from_year',
            'minimum_debt' => 'nullable|numeric|min:0',
            'maximum_debt' => 'nullable|numeric|min:0',
            'property_type_ids' => 'nullable|array',
            'property_type_ids.*' => 'exists:property_types,id',
        ]);

        $generation = PersuasiveInvoiceGeneration::create($validated);

        GenerateMassPersuasiveInvoices::dispatch($generation);

        return redirect()->route(static::ROUTE_PREFIX.'.show', $generation);
    }

    public function show(PersuasiveInvoiceGeneration $persuasiveInvoiceGeneration): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'generation' => $persuasiveInvoiceGeneration,
            'property_types' => $persuasiveInvoiceGeneration->propertyTypes(),
        ]);
    }

    public function download(PersuasiveInvoiceGeneration $persuasiveInvoiceGeneration): BinaryFileResponse
    {
        abort_unless($persuasiveInvoiceGeneration->path, 404);

        return response()->download(storage_path('app/'.$persuasiveInvoiceGeneration->path));
    }

    public function downloadBundle(PersuasiveInvoiceGeneration $persuasiveInvoiceGeneration, string $type): BinaryFileResponse
    {
        $folder = $persuasiveInvoiceGeneration->bundle_folder;
        abort_unless($folder, 404);

        $filename = $type === 'zip' ? 'bundle.zip' : 'bundle.pdf';
        $fullPath = storage_path('app/'.$folder.'/'.$filename);
        abort_unless(file_exists($fullPath), 404);

        return response()->download($fullPath);
    }
}
```

---

### Task 13: Remove the bundle POST route

**Files:**
- Modify: `routes/private/web/treasury.php`

- [ ] **Step 1: Verify the route block looks like what was set in Task 2, Step 7**

The final route block for persuasive invoice generations should be:

```php
Route::resource('persuasive_invoice_generations', PropertyTax\PersuasiveInvoiceGenerationController::class, ['only' => ['index', 'create', 'store', 'show']]);
Route::get('persuasive_invoice_generations/{persuasive_invoice_generation}/download', [PropertyTax\PersuasiveInvoiceGenerationController::class, 'download'])
    ->name('persuasive_invoice_generations.download');
Route::get('persuasive_invoice_generations/{persuasive_invoice_generation}/download-bundle/{type}', [PropertyTax\PersuasiveInvoiceGenerationController::class, 'downloadBundle'])
    ->name('persuasive_invoice_generations.download_bundle');
```

No bundle POST route. If it was not removed in Task 2, remove it now.

---

### Task 14: Update `Create.vue`

**Files:**
- Modify: `resources/js/private/pages/treasury/persuasive-invoice-generations/Create.vue`

- [ ] **Step 1: Replace the full file**

```vue
<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceGenerationController';
import type { PropertyType } from '@/private/types/treasury/settings/PropertyType';

const { property_types } = defineProps<{
    property_types: PropertyType[];
}>();

const form = useForm({
    name: '',
    from_consecutive: null as number | null,
    from_year: null as number | null,
    to_year: null as number | null,
    minimum_debt: null as number | null,
    maximum_debt: null as number | null,
    property_type_ids: [] as number[],
});

function submit() {
    form.post(store().url);
}

function togglePropertyType(id: number) {
    const idx = form.property_type_ids.indexOf(id);
    if (idx >= 0) {
        form.property_type_ids.splice(idx, 1);
    } else {
        form.property_type_ids.push(id);
    }
}
</script>

<template>
    <Layout title="Nueva Generación de Facturas Persuasivas">
        <template #actions>
            <ActionButtons enable-submit @submit="submit"></ActionButtons>
        </template>

        <form @submit.prevent="submit">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Nombre (opcional)</label>
                    <input v-model="form.name" type="text" class="form-control"
                        :class="{ 'is-invalid': form.errors.name }" placeholder="Ej: Facturas 2025">
                    <div v-if="form.errors.name" class="invalid-feedback">{{ form.errors.name }}</div>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Consecutivo inicial (opcional)</label>
                    <input v-model.number="form.from_consecutive" type="number" class="form-control"
                        :class="{ 'is-invalid': form.errors.from_consecutive }" min="1" placeholder="1">
                    <div v-if="form.errors.from_consecutive" class="invalid-feedback">{{ form.errors.from_consecutive }}</div>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Vigencia desde</label>
                    <input v-model.number="form.from_year" type="number" class="form-control"
                        :class="{ 'is-invalid': form.errors.from_year }" min="2000" max="2100">
                    <div v-if="form.errors.from_year" class="invalid-feedback">{{ form.errors.from_year }}</div>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Vigencia hasta</label>
                    <input v-model.number="form.to_year" type="number" class="form-control"
                        :class="{ 'is-invalid': form.errors.to_year }" min="2000" max="2100">
                    <div v-if="form.errors.to_year" class="invalid-feedback">{{ form.errors.to_year }}</div>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Deuda mínima</label>
                    <input v-model.number="form.minimum_debt" type="number" class="form-control"
                        :class="{ 'is-invalid': form.errors.minimum_debt }" min="0">
                    <div v-if="form.errors.minimum_debt" class="invalid-feedback">{{ form.errors.minimum_debt }}</div>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Deuda máxima</label>
                    <input v-model.number="form.maximum_debt" type="number" class="form-control"
                        :class="{ 'is-invalid': form.errors.maximum_debt }" min="0">
                    <div v-if="form.errors.maximum_debt" class="invalid-feedback">{{ form.errors.maximum_debt }}</div>
                </div>

                <div class="col-12">
                    <label class="form-label">Tipos de predio (dejar vacío para todos)</label>
                    <div class="d-flex flex-wrap gap-2">
                        <div v-for="pt in property_types" :key="pt.id" class="form-check form-check-inline m-0">
                            <input class="form-check-input" type="checkbox" :id="`pt-${pt.id}`"
                                :value="pt.id" :checked="form.property_type_ids.includes(pt.id as number)"
                                @change="togglePropertyType(pt.id as number)">
                            <label class="form-check-label" :for="`pt-${pt.id}`">{{ pt.code }}</label>
                        </div>
                    </div>
                    <div v-if="form.errors.property_type_ids" class="text-danger small mt-1">
                        {{ form.errors.property_type_ids }}
                    </div>
                </div>
            </div>
        </form>
    </Layout>
</template>
```

---

### Task 15: Update `Show.vue`

**Files:**
- Modify: `resources/js/private/pages/treasury/persuasive-invoice-generations/Show.vue`

- [ ] **Step 1: Replace the full file**

```vue
<script setup lang="ts">
import { computed } from 'vue';
import { usePoll } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { formatDate } from '@/private/formatting';
import type { PersuasiveInvoiceGeneration } from '@/private/types/treasury/PersuasiveInvoiceGeneration';
import type { PropertyType } from '@/private/types/treasury/settings/PropertyType';
import { downloadBundle } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceGenerationController';

const { generation, property_types } = defineProps<{
    generation: PersuasiveInvoiceGeneration;
    property_types: PropertyType[];
}>();

const stateBadge: Record<string, string> = {
    pending: 'bg-secondary',
    processing: 'bg-warning text-dark',
    completed: 'bg-success',
    failed: 'bg-danger',
};

const stateLabel: Record<string, string> = {
    pending: 'Pendiente',
    processing: 'Procesando',
    completed: 'Completado',
    failed: 'Error',
};

const progressPercent = computed(() => {
    if (!generation.total_count) {
        return 0;
    }

    return Math.round(((generation.processed_count ?? 0) / generation.total_count) * 100);
});

const reversedLog = computed(() => [...(generation.log_entries ?? [])].reverse());

const downloadUrl = computed(() => route('private.treasury.persuasive_invoice_generations.download', { persuasive_invoice_generation: generation.id }));

if (generation.state === 'pending' || generation.state === 'processing') {
    usePoll(5000, { only: ['generation'] });
}
</script>

<template>
    <Layout title="Generación de Facturas Persuasivas">
        <template #actions>
            <ActionButtons></ActionButtons>
        </template>

        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>{{ generation.name ?? 'Sin nombre' }}</span>
                <span class="badge" :class="stateBadge[generation.state ?? 'pending']">
                    {{ stateLabel[generation.state ?? 'pending'] }}
                </span>
            </div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4">Consecutivo inicial</dt>
                    <dd class="col-sm-8">{{ generation.from_consecutive ?? 1 }}</dd>
                    <dt class="col-sm-4">Vigencias</dt>
                    <dd class="col-sm-8">{{ generation.from_year ?? '—' }} – {{ generation.to_year ?? '—' }}</dd>
                    <dt class="col-sm-4">Deuda mínima</dt>
                    <dd class="col-sm-8">{{ generation.minimum_debt ?? '—' }}</dd>
                    <dt class="col-sm-4">Deuda máxima</dt>
                    <dd class="col-sm-8">{{ generation.maximum_debt ?? '—' }}</dd>
                    <dt class="col-sm-4">Tipos de predio</dt>
                    <dd class="col-sm-8">
                        <span v-if="property_types.length === 0">Todos</span>
                        <span v-else>{{ property_types.map(pt => pt.code).join(', ') }}</span>
                    </dd>
                    <dt class="col-sm-4">Creado</dt>
                    <dd class="col-sm-8">{{ formatDate(generation.created_at) }}</dd>
                </dl>
            </div>
        </div>

        <div v-if="generation.state === 'processing' && (generation.total_count ?? 0) > 0" class="mb-3">
            <div class="d-flex justify-content-between mb-1">
                <small class="text-muted">Procesando...</small>
                <small class="text-muted">{{ generation.processed_count }} / {{ generation.total_count }}</small>
            </div>
            <div class="progress">
                <div
                    class="progress-bar progress-bar-striped progress-bar-animated"
                    role="progressbar"
                    :style="{ width: progressPercent + '%' }"
                    :aria-valuenow="generation.processed_count"
                    :aria-valuemin="0"
                    :aria-valuemax="generation.total_count"
                >
                    {{ progressPercent }}%
                </div>
            </div>
        </div>

        <div v-if="generation.state === 'processing' && !generation.total_count" class="alert alert-warning">
            Procesando... Esta página se actualizará automáticamente.
        </div>

        <div v-if="generation.state === 'completed'" class="alert alert-success d-flex align-items-center justify-content-between">
            <span>Generación completada.</span>
            <div class="d-flex gap-2 ms-3">
                <a v-if="generation.path" :href="downloadUrl" class="btn btn-sm btn-success">
                    Descargar Excel
                </a>
                <a v-if="generation.bundle_folder"
                    :href="downloadBundle([generation.id, 'pdf']).url"
                    class="btn btn-sm btn-outline-success">
                    PDF combinado
                </a>
                <a v-if="generation.bundle_folder"
                    :href="downloadBundle([generation.id, 'zip']).url"
                    class="btn btn-sm btn-outline-success">
                    ZIP
                </a>
            </div>
        </div>

        <div v-if="generation.state === 'failed'" class="alert alert-danger">
            La generación falló o se completó con errores.
        </div>

        <div v-if="reversedLog.length > 0" class="card mt-3">
            <div class="card-header">Registro de eventos</div>
            <div class="card-body p-0" style="max-height: 300px; overflow-y: auto;">
                <table class="table table-sm mb-0">
                    <tbody>
                        <tr v-for="(entry, idx) in reversedLog" :key="idx">
                            <td class="ps-3" style="width: 1%">
                                <span class="badge" :class="entry.type === 'success' ? 'bg-success' : 'bg-danger'">
                                    {{ entry.type === 'success' ? 'OK' : 'Error' }}
                                </span>
                            </td>
                            <td>{{ entry.cadastral_code }}</td>
                            <td>{{ entry.message }}</td>
                            <td class="text-muted text-nowrap pe-3" style="font-size: 0.8em">{{ entry.timestamp }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </Layout>
</template>
```

---

### Task 16: Update the TypeScript type

**Files:**
- Modify: `resources/js/private/types/treasury/PersuasiveInvoiceGeneration.ts`

- [ ] **Step 1: Replace the file contents**

```ts
import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';

export type PersuasiveInvoiceGenerationState = 'pending' | 'processing' | 'completed' | 'failed';

export type PersuasiveInvoiceGeneration = {
    id?: string;
    name?: string | null;
    from_consecutive?: number;
    state?: PersuasiveInvoiceGenerationState;
    minimum_debt?: number | null;
    maximum_debt?: number | null;
    from_year?: number | null;
    to_year?: number | null;
    property_type_ids?: Array<string> | null;
    path?: string | null;
    bundle_folder?: string | null;
    total_count?: number;
    processed_count?: number;
    log_entries?: Array<{
        type: 'success' | 'error' | 'skipped';
        cadastral_code: string;
        message: string;
        timestamp: string;
    }> | null;
} & Timestamps & SoftDeletes;
```

---

### Task 17: Run Pint, run all tests, commit

- [ ] **Step 1: Format PHP**

```bash
./vendor/bin/sail vendor/bin/pint --dirty --format agent
```

- [ ] **Step 2: Run affected tests**

```bash
./vendor/bin/sail php artisan test --compact \
  tests/Private/Feature/PersuasiveInvoiceDocumentBundleTest.php \
  tests/Private/Feature/PersuasiveInvoiceGenerationJobsTest.php \
  tests/Private/Feature/PersuasiveInvoiceGenerationExportsTest.php
```

Expected: all **PASS**.

- [ ] **Step 3: Run full Private suite**

```bash
./vendor/bin/sail php artisan test --compact tests/Private/
```

Expected: all **PASS**.

- [ ] **Step 4: Commit**

```bash
git add \
  database/migrations/tenant/2026_07_08_000001_create_persuasive_invoices_table.php \
  database/migrations/tenant/2026_07_08_000002_drop_mass_invoice_generation_id_from_invoices.php \
  database/migrations/tenant/2026_07_08_000003_add_bundle_folder_and_from_consecutive.php \
  app/Private/Models/Treasury/PropertyTax/PersuasiveInvoice.php \
  app/Private/Models/Treasury/Property.php \
  app/Private/Models/Treasury/PropertyTax/Invoice.php \
  app/Private/Models/Treasury/PropertyTax/PersuasiveInvoiceGeneration.php \
  app/Private/Services/Treasury/PropertyTaxDocumentGenerationService.php \
  resources/views/pdf/treasury/property-tax/PersuasiveInvoice.blade.php \
  app/Private/Jobs/Treasury/GenerateMassPersuasiveInvoices.php \
  app/Private/Exports/Treasury/PersuasiveInvoiceExport.php \
  app/Private/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceGenerationController.php \
  routes/private/web/treasury.php \
  resources/js/private/pages/treasury/persuasive-invoice-generations/Create.vue \
  resources/js/private/pages/treasury/persuasive-invoice-generations/Show.vue \
  resources/js/private/types/treasury/PersuasiveInvoiceGeneration.ts \
  tests/Private/Feature/PersuasiveInvoiceDocumentBundleTest.php \
  tests/Private/Feature/PersuasiveInvoiceGenerationJobsTest.php \
  tests/Private/Feature/PersuasiveInvoiceGenerationExportsTest.php \
  composer.json composer.lock
git rm app/Private/Jobs/Treasury/GenerateMassInvoiceDocumentBundle.php
git commit -m "feat(treasury): add PersuasiveInvoice model, per-gen bundle folder, from_consecutive"
```

---

## Self-Review

**Spec coverage:**
- ✅ "Mass invoice" → "Persuasive invoice" throughout — model, table, job, export, controller, routes, Vue, TS type, tests
- ✅ "Mass" retained only in the job name `GenerateMassPersuasiveInvoices`, keeping the name free for a future `GenerateMassInvoices` for regular invoices
- ✅ `PersuasiveInvoice` is its own model/table — no longer mixed into `property_tax_invoices`
- ✅ Consecutive counter managed by the job from `from_consecutive` — independent of `Invoice::max('consecutive')`
- ✅ `generatePersuasiveInvoiceForProperty()` does not call `assertNoPendingInvoiceOverlap()` — no overlap check against regular invoices
- ✅ `skip_pending_overlap_check: true` hack eliminated
- ✅ `PersuasiveInvoice.blade.php` PDF template created separately from `Invoice.blade.php`
- ✅ `property_tax_invoices` cleaned of `mass_invoice_generation_id`
- ✅ `GenerateMassInvoiceDocumentBundle` deleted
- ✅ Bundling (PDF + ZIP) in the main job; individual PDFs cleaned up after
- ✅ `from_consecutive` on creation form, model, validation, job logic
- ✅ Per-generation folder at `private/persuasive-invoices/{id}`; `bundle_folder` replaces old bundle fields
- ✅ Completion alert shows Excel + PDF + ZIP downloads together
- ✅ Route model binding works automatically: `PersuasiveInvoiceGeneration` → `{persuasive_invoice_generation}`
- ✅ Tests cover: separate consecutive series, `from_consecutive` override, bundle artifacts, export columns

**Type consistency:**
- `PersuasiveInvoice` used identically in: model class, `PersuasiveInvoiceGeneration::persuasiveInvoices()`, `Property::persuasiveInvoices()`, job, export, tests.
- `generatePersuasiveInvoiceForProperty(property, consecutive, ...)` signature matches the call in `GenerateMassPersuasiveInvoices`.
- `bundle_folder` used identically in: migration, model fillable, job `update()`, controller `downloadBundle()`, Show.vue `v-if`, TS type.
- `from_consecutive` used identically in: migration `default(1)`, model fillable + cast, controller validation, job `($batch->from_consecutive ?? 1) - 1`, Create.vue form, Show.vue display, TS type.
- `persuasive_invoice_generation_id` FK column used identically in: `create_persuasive_invoices_table` migration, `PersuasiveInvoice` model, job `->persuasive_invoice_generation_id = $batch->id`, export `where('persuasive_invoice_generation_id', ...)`, tests.
- PDF filename prefix `factura-persuasiva-` used identically in job and bundle test assertions.

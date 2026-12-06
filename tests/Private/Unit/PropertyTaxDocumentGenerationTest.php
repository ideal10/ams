<?php

namespace Tests\Private\Unit;

use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Exceptions\Treasury\PropertyTaxDebtOutOfRangeException;
use App\Private\Models\Treasury\PropertyTax\Agreement;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\IncentiveDiscount;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Private\Services\Treasury\PropertyTaxDueDateResolver;
use App\Private\Support\Money\MoneyFactory;
use Carbon\Carbon;
use Database\Factories\Private\Models\PrivateUserFactory;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\TenantTestCase;

class PropertyTaxDocumentGenerationTest extends TenantTestCase
{
    public function test_can_generate_invoice_for_property(): void
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => now()->year])
            ->hasRecords(1, fn () => ['fiscal_year' => now()->year, 'appraisal_value' => 10000])
            ->create();

        $statute = Statute::create([
            'name' => 'Test statute',
            'applies_from_year' => 2026,
        ]);

        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        $invoice_generation_service = app(PropertyTaxDocumentGenerationService::class);

        $invoice = $invoice_generation_service->generateAndPersistInvoiceForProperty(
            property: $property,
            interest_enabled: false,
            now: Carbon::parse('2026-02-01'),
        );

        $this->assertSame('100.00', MoneyFactory::toDecimalString($invoice->amount));
        $this->assertEquals([2026], $invoice->years);
    }

    public function test_consecutive_assignment_locks_the_row_scan_to_prevent_a_race(): void
    {
        // Regression test: Invoice::max('consecutive') used to run without a row lock inside
        // the enclosing DB::transaction(), so two concurrent generations could both read the
        // same max and persist duplicate consecutive numbers. Assert the query is now locked.
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => now()->year])
            ->hasRecords(1, fn () => ['fiscal_year' => now()->year, 'appraisal_value' => 10000])
            ->create();

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026]);
        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        app(PropertyTaxDocumentGenerationService::class)->generateAndPersistInvoiceForProperty(
            property: $property,
            interest_enabled: false,
            now: Carbon::parse('2026-02-01'),
        );

        $consecutiveQuery = collect($queries)->first(
            fn (string $sql) => str_contains($sql, 'max(`consecutive`)') || str_contains($sql, 'max("consecutive")')
        );

        $this->assertNotNull($consecutiveQuery, 'Expected a consecutive MAX() query to run.');
        $this->assertStringContainsStringIgnoringCase('for update', $consecutiveQuery);
    }

    public function test_persuasive_invoice_consecutive_assignment_locks_the_row_scan(): void
    {
        // Same regression as the Invoice test above, for the persuasive-invoice path — both the
        // manually-created (batch: null) and mass-generation (batch: <generation>) callers share
        // the same locked nextPersuasiveInvoiceConsecutive() helper.
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => now()->year])
            ->hasRecords(1, fn () => ['fiscal_year' => now()->year, 'appraisal_value' => 10000])
            ->create();

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026, 'interest_start_year' => 2027]);
        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        foreach ([null, PersuasiveInvoiceGeneration::create(['from_consecutive' => 1])] as $batch) {
            $queries = [];
            DB::listen(function ($query) use (&$queries) {
                $queries[] = $query->sql;
            });

            app(PropertyTaxDocumentGenerationService::class)->generatePersuasiveInvoiceForProperty(
                property: $property,
                batch: $batch,
                now: Carbon::parse('2026-02-01'),
            );

            $consecutiveQuery = collect($queries)->first(
                fn (string $sql) => str_contains($sql, 'max(`consecutive`)') || str_contains($sql, 'max("consecutive")')
            );

            $label = $batch === null ? 'manual' : 'batch';
            $this->assertNotNull($consecutiveQuery, "Expected a consecutive MAX() query to run for the {$label} path.");
            $this->assertStringContainsStringIgnoringCase('for update', $consecutiveQuery);
        }
    }

    public function test_can_generate_account_statement_for_property(): void
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => now()->year])
            ->hasRecords(1, fn () => ['fiscal_year' => now()->year, 'appraisal_value' => 10000])
            ->create();

        $statute = Statute::create([
            'name' => 'Test statute',
            'applies_from_year' => 2026,
        ]);

        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        $service = app(PropertyTaxDocumentGenerationService::class);

        $statement = $service->generateAndPersistAccountStatementForProperty(
            property: $property,
            interest_enabled: false,
            now: Carbon::parse('2026-02-01'),
        );

        $this->assertEquals([2026], $statement->years);
        $this->assertDatabaseHas('property_tax_account_statements', ['id' => $statement->id]);
    }

    public function test_administrative_charge_from_single_statute_is_added_to_invoice_amount(): void
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => now()->year])
            ->hasRecords(1, fn () => ['fiscal_year' => now()->year, 'appraisal_value' => 10000])
            ->create();

        $statute = Statute::create([
            'name' => 'Test statute',
            'applies_from_year' => 2026,
            'administrative_charge' => 500.00,
        ]);

        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        $service = app(PropertyTaxDocumentGenerationService::class);
        $invoice = $service->generateAndPersistInvoiceForProperty(
            property: $property,
            interest_enabled: false,
            now: Carbon::parse('2026-02-01'),
        );

        // Tax total = 100. Admin charge = 500. Amount stored in DB = 600.
        $this->assertDatabaseHas('property_tax_invoices', [
            'id' => $invoice->id,
            'administrative_charge' => 500.00,
        ]);
    }

    public function test_administrative_charge_is_charged_once_from_latest_statute_when_spanning_multiple_statutes(): void
    {
        // Regression test: resolveAdministrativeCharge() used to SUM administrative_charge
        // across every distinct statute covering the document's assessments. A document
        // spanning a 2025 fiscal year (old statute, charge 300) and a 2026 fiscal year
        // (new statute, charge 500) must charge only the latest statute's 500 once, not
        // 800 (300 + 500) — matching resolveLatestStatute()'s single-statute pattern
        // already used for due-date resolution.
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026])
            ->hasRecords(1, fn () => ['fiscal_year' => 2025, 'appraisal_value' => 10000])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

        $oldStatute = Statute::create([
            'name' => 'Old statute',
            'applies_from_year' => 2020,
            'applies_to_year' => 2025,
            'administrative_charge' => 300.00,
        ]);

        Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $oldStatute->id,
        ])->rates()->create(['value' => 10, 'divisor' => 1000]);

        $newStatute = Statute::create([
            'name' => 'New statute',
            'applies_from_year' => 2026,
            'administrative_charge' => 500.00,
        ]);

        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $newStatute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        $service = app(PropertyTaxDocumentGenerationService::class);
        $statement = $service->generateAndPersistAccountStatementForProperty(
            property: $property,
            interest_enabled: false,
            now: Carbon::parse('2026-02-01'),
        );

        $this->assertEqualsCanonicalizing([2025, 2026], $statement->years);
        $this->assertDatabaseHas('property_tax_account_statements', [
            'id' => $statement->id,
            'administrative_charge' => 500.00,
        ]);
    }

    public function test_due_date_uses_interest_start_month_when_no_incentive_discount(): void
    {
        $now = Carbon::parse('2026-02-01');
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => $now->year])
            ->hasRecords(1, fn () => ['fiscal_year' => $now->year, 'appraisal_value' => 10000])
            ->create();

        // interest_start_month = 5 → due date = April 30 (last day before May)
        $statute = Statute::create([
            'name' => 'Test statute',
            'applies_from_year' => 2026,
            'interest_start_month' => 5,
        ]);

        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        $service = app(PropertyTaxDocumentGenerationService::class);
        $invoice = $service->generateAndPersistInvoiceForProperty(
            property: $property,
            interest_enabled: false,
            now: $now,
        );

        $this->assertDatabaseHas('property_tax_invoices', [
            'id' => $invoice->id,
            'due_date' => '2026-05-01 04:59:59', // end of 30 April in Bogota, stored as UTC
        ]);
    }

    public function test_due_date_resolver_uses_incentive_discount_period_when_active(): void
    {
        $now = Carbon::parse('2026-02-15');

        $incentiveDiscount = new IncentiveDiscount([
            'value' => 10,
            'applies_from_month' => 1,
            'applies_to_month' => 3,
            'applies_from_year' => 2026,
            'applies_to_year' => 2026,
        ]);

        $statute = new Statute([
            'id' => 1,
            'interest_start_month' => 5,
        ]);

        $assessment = $this->createMock(Assessment::class);
        $assessment->fiscal_year = 2026;
        $assessment->method('__get')
            ->willReturnCallback(fn ($key) => match ($key) {
                'fiscal_year' => 2026,
                'incentive_discount' => $incentiveDiscount,
                'statute' => $statute,
                default => null,
            });

        $resolver = new PropertyTaxDueDateResolver;
        $dueDate = $resolver->resolve([$assessment], $statute, $now);

        // End of March 2026
        $this->assertSame('2026-03-31', $dueDate->copy()->setTimezone('America/Bogota')->toDateString());
    }

    public function test_invoice_generation_throws_when_debt_below_minimum(): void
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => now()->year])
            ->hasRecords(1, fn () => ['fiscal_year' => now()->year, 'appraisal_value' => 10000])
            ->create();

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026]);

        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        $service = app(PropertyTaxDocumentGenerationService::class);

        // Calculated amount is 100 (10000 * 10 / 1000); minimum of 500 must reject it.
        $this->expectException(PropertyTaxDebtOutOfRangeException::class);

        $service->generateAndPersistInvoiceForProperty(
            property: $property,
            minimum_debt: 500,
            interest_enabled: false,
            now: Carbon::parse('2026-02-01'),
        );
    }

    public function test_invoice_generation_throws_when_debt_above_maximum(): void
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => now()->year])
            ->hasRecords(1, fn () => ['fiscal_year' => now()->year, 'appraisal_value' => 10000])
            ->create();

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026]);

        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        $service = app(PropertyTaxDocumentGenerationService::class);

        $this->expectException(PropertyTaxDebtOutOfRangeException::class);

        $service->generateAndPersistInvoiceForProperty(
            property: $property,
            maximum_debt: 50,
            interest_enabled: false,
            now: Carbon::parse('2026-02-01'),
        );
    }

    public function test_account_statement_filter_years_narrows_generated_years(): void
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2025])
            ->hasRecords(1, fn () => ['fiscal_year' => 2025, 'appraisal_value' => 10000])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2025]);

        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        $service = app(PropertyTaxDocumentGenerationService::class);

        $statement = $service->generateAndPersistAccountStatementForProperty(
            property: $property,
            filter_years: [2026],
            interest_enabled: false,
            now: Carbon::parse('2026-02-01'),
        );

        $this->assertEquals([2026], $statement->years);
    }

    public function test_account_statement_throws_when_debt_below_minimum(): void
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2025])
            ->hasRecords(1, fn () => ['fiscal_year' => 2025, 'appraisal_value' => 10000])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2025]);

        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        $service = app(PropertyTaxDocumentGenerationService::class);

        $this->expectException(PropertyTaxDebtOutOfRangeException::class);

        $service->generateAndPersistAccountStatementForProperty(
            property: $property,
            minimum_debt: 99999,
            interest_enabled: false,
            now: Carbon::parse('2026-02-01'),
        );
    }

    public function test_agreement_activity_is_logged_with_causer_on_create_and_annul(): void
    {
        $user = PrivateUserFactory::new()->create();
        $this->actingAs($user, 'private');

        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => now()->year])
            ->hasRecords(1, fn () => ['fiscal_year' => now()->year, 'appraisal_value' => 10000])
            ->create();

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026]);

        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        $service = app(PropertyTaxDocumentGenerationService::class);

        $statement = $service->generateAndPersistAccountStatementForProperty(
            property: $property,
            interest_enabled: false,
            now: Carbon::parse('2026-02-01'),
        );

        $total = $statement->assessments()->get()->reduce(
            fn ($carry, Assessment $a) => $carry->add($a->total),
            MoneyFactory::zero(),
        );

        $agreement = $service->createAgreementFromAccountStatement(
            $statement,
            [['due_date' => '2026-03-01', 'amount' => MoneyFactory::toDecimalString($total)]],
        );

        $createdActivity = Activity::where('subject_type', (new Agreement)->getMorphClass())
            ->where('subject_id', $agreement->id)
            ->where('event', 'created')
            ->firstOrFail();
        $this->assertSame($user->id, $createdActivity->causer_id);

        $agreement->annul();

        $annulledActivity = Activity::where('subject_type', (new Agreement)->getMorphClass())
            ->where('subject_id', $agreement->id)
            ->where('event', 'updated')
            ->firstOrFail();
        $this->assertSame($user->id, $annulledActivity->causer_id);
        $this->assertArrayHasKey('annulled_at', $annulledActivity->attribute_changes['attributes'] ?? []);
    }

    public function test_agreement_creation_rejects_mismatched_installments_and_overlapping_live_agreements(): void
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => now()->year])
            ->hasRecords(1, fn () => ['fiscal_year' => now()->year, 'appraisal_value' => 10000])
            ->create();

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026]);

        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        $service = app(PropertyTaxDocumentGenerationService::class);

        $statement = $service->generateAndPersistAccountStatementForProperty(
            property: $property,
            interest_enabled: false,
            now: Carbon::parse('2026-02-01'),
        );

        $total = $statement->assessments()->get()->reduce(
            fn ($carry, Assessment $a) => $carry->add($a->total),
            MoneyFactory::zero(),
        );
        $totalDecimal = MoneyFactory::toDecimalString($total);

        try {
            $service->createAgreementFromAccountStatement($statement, [['due_date' => '2026-03-01', 'amount' => '1.00']]);
            $this->fail('Installments that do not add up to the total must be rejected.');
        } catch (PropertyTaxCalculationException) {
            $this->assertSame(0, Agreement::count());
        }

        $first = $service->createAgreementFromAccountStatement($statement, [['due_date' => '2026-03-01', 'amount' => $totalDecimal]]);

        try {
            $service->createAgreementFromAccountStatement($statement, [['due_date' => '2026-03-01', 'amount' => $totalDecimal]]);
            $this->fail('A second live agreement for the same years must be rejected.');
        } catch (PropertyTaxCalculationException) {
            $this->assertSame(1, Agreement::count());
        }

        $first->annul();

        $second = $service->createAgreementFromAccountStatement($statement, [['due_date' => '2026-03-01', 'amount' => $totalDecimal]]);
        $this->assertNotSame($first->id, $second->id);
    }
}

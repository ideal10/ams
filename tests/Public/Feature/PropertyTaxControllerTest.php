<?php

namespace Tests\Public\Feature;

use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Models\Treasury\InterestRate;
use App\Private\Models\Treasury\PropertyTax\AccountStatement;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\PropertyTaxCalculationService;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Carbon\Carbon;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class PropertyTaxControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_index_redacts_main_owner_name(): void
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => [
                'name' => 'Juan Carlos Perez',
                'identification_number' => '12345678',
                'is_main' => true,
                'fiscal_year' => 2026,
            ])
            ->create();

        $response = $this->get(route('public.property-tax.index', ['search' => $property->id], false));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->has('properties.data.0.latest_main_owner.name')
            ->where('properties.data.0.latest_main_owner.name', fn ($name) => str_starts_with($name, 'Jua') && str_contains($name, '***'))
        );
    }

    public function test_index_does_not_expose_full_owner_name(): void
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => [
                'name' => 'Juan Carlos Perez',
                'identification_number' => '12345678',
                'is_main' => true,
                'fiscal_year' => 2026,
            ])
            ->create();

        $response = $this->get(route('public.property-tax.index', ['search' => $property->id], false));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->where('properties.data.0.latest_main_owner.name', fn ($name) => ! str_contains($name, 'Carlos Perez'))
        );
    }

    public function test_show_does_not_include_owners_prop(): void
    {
        $property = PropertyFactory::new()->create();

        $response = $this->get(route('public.property-tax.show', ['property' => $property->id], false));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page->missing('owners'));
    }

    public function test_show_includes_property_tax_modifier_lookups(): void
    {
        $property = PropertyFactory::new()->create();

        $response = $this->get(route('public.property-tax.show', ['property' => $property->id], false));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->has('lookups.propertyTypes')
            ->has('lookups.economicDestinations')
            ->has('lookups.fiscalUnitRanges')
        );
    }

    public function test_show_includes_invoices_and_account_statements(): void
    {
        $property = PropertyFactory::new()->create();

        Invoice::create([
            'property_id' => $property->id,
            'consecutive' => 1,
            'amount' => 50000,
            'years' => [2024],
            'due_date' => now()->addMonth(),
        ]);

        AccountStatement::create([
            'property_id' => $property->id,
            'consecutive' => 1,
            'years' => [2024],
            'valid_before' => now()->addMonth(),
            'ip' => '127.0.0.1',
        ]);

        $response = $this->get(route('public.property-tax.show', ['property' => $property->id], false));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->has('invoices', 1)
            ->has('accountStatements', 1)
        );
    }

    public function test_download_invoice_returns_404_for_wrong_property(): void
    {
        $property = PropertyFactory::new()->create();
        $otherProperty = PropertyFactory::new()->create();

        $invoice = Invoice::create([
            'property_id' => $otherProperty->id,
            'consecutive' => 1,
            'amount' => 50000,
            'years' => [2024],
            'due_date' => now()->addMonth(),
        ]);

        $response = $this->get(route('public.property-tax.invoice.download', [
            'property' => $property->id,
            'invoice' => $invoice->id,
        ], false));

        $response->assertStatus(404);
    }

    public function test_download_account_statement_returns_404_for_wrong_property(): void
    {
        $property = PropertyFactory::new()->create();
        $otherProperty = PropertyFactory::new()->create();

        $statement = AccountStatement::create([
            'property_id' => $otherProperty->id,
            'consecutive' => 1,
            'years' => [2024],
            'valid_before' => now()->addMonth(),
            'ip' => '127.0.0.1',
        ]);

        $response = $this->get(route('public.property-tax.account-statement.download', [
            'property' => $property->id,
            'account_statement' => $statement->id,
        ], false));

        $response->assertStatus(404);
    }

    /**
     * Regression test: AssessmentDetail::rate() was renamed to conceptRate()
     * during the Concept/ConceptRate refactor, but this controller's download
     * eager-loads ('assessments.details.rate') were never updated, so every
     * invoice/account-statement PDF download threw a RelationNotFoundException.
     * The 404 tests above never exercise this because they short-circuit
     * before the eager-load runs.
     */
    public function test_download_invoice_returns_pdf_for_invoice_with_assessment_data(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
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
        InterestRate::create(['applies_in_year' => 2026, 'applies_in_month' => 2, 'late_rate' => 0, 'current_rate' => 0]);

        $invoice = app(PropertyTaxDocumentGenerationService::class)->generateAndPersistInvoiceForProperty(
            property: $property,
            interest_enabled: false,
            now: Carbon::parse('2026-02-01'),
        );

        $response = $this->get(route('public.property-tax.invoice.download', [
            'property' => $property->id,
            'invoice' => $invoice->id,
        ], false));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_download_account_statement_returns_pdf_for_account_statement_with_assessment_data(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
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
        InterestRate::create(['applies_in_year' => 2026, 'applies_in_month' => 2, 'late_rate' => 0, 'current_rate' => 0]);

        $accountStatement = app(PropertyTaxDocumentGenerationService::class)->generateAndPersistAccountStatementForProperty(
            property: $property,
            interest_enabled: false,
            now: Carbon::parse('2026-02-01'),
        );

        $response = $this->get(route('public.property-tax.account-statement.download', [
            'property' => $property->id,
            'account_statement' => $accountStatement->id,
        ], false));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_show_flashes_generic_message_and_no_raw_exception_detail_on_calculation_failure(): void
    {
        $property = PropertyFactory::new()->create();

        $this->mock(PropertyTaxCalculationService::class)
            ->shouldReceive('calculate')
            ->andThrow(new PropertyTaxCalculationException('exceptions.private.treasury.no_applicable_interest_rate'));

        $response = $this->get(route('public.property-tax.show', ['property' => $property->id], false));

        $response->assertStatus(200);
        $response->assertSessionHas('public.error', __('exceptions.generic.public'));

        $flash = session('public.error');
        $this->assertStringNotContainsString('Exception', $flash);
        $this->assertStringNotContainsString('interés', $flash);
    }

    public function test_show_serializes_paginated_assessments_as_a_list_on_later_pages(): void
    {
        $property = PropertyFactory::new()->create();

        $this->mock(PropertyTaxCalculationService::class)
            ->shouldReceive('calculate')
            ->andReturn(array_map(fn (int $year) => ['fiscal_year' => $year], range(2010, 2019)));

        $response = $this->get(route('public.property-tax.show', ['property' => $property->id, 'assessments' => 2], false));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->has('assessments.data', 5)
            ->where('assessments.data.0.fiscal_year', 2014)
        );
    }
}

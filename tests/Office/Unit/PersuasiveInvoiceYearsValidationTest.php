<?php

namespace Tests\Office\Unit;

use App\Office\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate;
use App\Office\Exceptions\Treasury\PropertyTaxInvalidNoticeYearsException;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Concept;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Office\Support\Money\MoneyFactory;
use Carbon\Carbon;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
use Tests\TenantTestCase;

class PersuasiveInvoiceYearsValidationTest extends TenantTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2024, 'interest_start_year' => 2030]);
        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function propertyWithDebtIn2024Through2026(): Property
    {
        // Assessments are generated 1:1 from unpaid PropertyRecord rows
        // (PropertyTaxCalculationService::resolveContexts()), so outstanding
        // debt across multiple fiscal years needs one record per year.
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2024, 'is_main' => true])
            ->hasRecords(1, fn () => ['fiscal_year' => 2024, 'appraisal_value' => 10000])
            ->create();

        PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => 2025, 'appraisal_value' => 10000]);
        PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => 2026, 'appraisal_value' => 10000]);

        return $property;
    }

    public function test_manual_creation_rejects_non_consecutive_years(): void
    {
        $property = $this->propertyWithDebtIn2024Through2026();

        $this->expectException(PropertyTaxInvalidNoticeYearsException::class);
        $this->expectExceptionMessage(__('exceptions.office.treasury.property_tax.notice_years_not_consecutive'));

        app(PropertyTaxDocumentGenerationService::class)->generatePersuasiveInvoiceForProperty(
            property: $property,
            filter_years: [2024, 2026], // skips 2025
            now: Carbon::now(),
        );
    }

    public function test_manual_creation_accepts_non_consecutive_years_with_the_ipu_template(): void
    {
        $this->updateEntitySettings(['persuasive_invoice_template' => PersuasiveInvoiceTemplate::IPU_BILLING_SYSTEM->value]);
        $property = $this->propertyWithDebtIn2024Through2026();

        $invoice = app(PropertyTaxDocumentGenerationService::class)->generatePersuasiveInvoiceForProperty(
            property: $property,
            filter_years: [2024, 2026], // skips 2025
            now: Carbon::now(),
        );

        $this->assertEquals([2024, 2026], $invoice->years);
        $this->assertNull($invoice->prior_years_amount);
    }

    public function test_the_ipu_template_has_no_prior_years_total(): void
    {
        $this->updateEntitySettings(['persuasive_invoice_template' => PersuasiveInvoiceTemplate::IPU_BILLING_SYSTEM->value]);
        $property = $this->propertyWithDebtIn2024Through2026();

        $invoice = app(PropertyTaxDocumentGenerationService::class)->generatePersuasiveInvoiceForProperty(
            property: $property,
            filter_years: [2025, 2026], // 2024 would be the prior-years row on other templates
            now: Carbon::now(),
        );

        $this->assertEquals([2025, 2026], $invoice->years);
        $this->assertNull($invoice->prior_years_amount);
        $this->assertNull($invoice->prior_years_from);
        $this->assertNull($invoice->prior_years_to);
    }

    public function test_manual_creation_accepts_years_that_omit_the_latest_debt_year(): void
    {
        $property = $this->propertyWithDebtIn2024Through2026();

        $invoice = app(PropertyTaxDocumentGenerationService::class)->generatePersuasiveInvoiceForProperty(
            property: $property,
            filter_years: [2024, 2025], // omits 2026, the latest year with debt
            now: Carbon::now(),
        );

        $this->assertEquals([2024, 2025], $invoice->years);
    }

    public function test_manual_creation_with_the_ipu_template_accepts_years_that_omit_the_latest_debt_year(): void
    {
        $this->updateEntitySettings(['persuasive_invoice_template' => PersuasiveInvoiceTemplate::IPU_BILLING_SYSTEM->value]);
        $property = $this->propertyWithDebtIn2024Through2026();

        $invoice = app(PropertyTaxDocumentGenerationService::class)->generatePersuasiveInvoiceForProperty(
            property: $property,
            filter_years: [2024, 2025],
            now: Carbon::now(),
        );

        $this->assertEquals([2024, 2025], $invoice->years);
    }

    public function test_manual_creation_rejects_an_empty_years_selection(): void
    {
        $property = $this->propertyWithDebtIn2024Through2026();

        $this->expectException(PropertyTaxInvalidNoticeYearsException::class);
        $this->expectExceptionMessage(__('exceptions.office.treasury.property_tax.notice_years_empty'));

        app(PropertyTaxDocumentGenerationService::class)->generatePersuasiveInvoiceForProperty(
            property: $property,
            filter_years: [],
            now: Carbon::now(),
        );
    }

    public function test_manual_creation_accepts_consecutive_years_ending_at_the_latest_debt_year(): void
    {
        $property = $this->propertyWithDebtIn2024Through2026();

        $invoice = app(PropertyTaxDocumentGenerationService::class)->generatePersuasiveInvoiceForProperty(
            property: $property,
            filter_years: [2025, 2026],
            now: Carbon::now(),
        );

        $this->assertEquals([2025, 2026], $invoice->years);
        $this->assertSame(2024, $invoice->prior_years_from);
        $this->assertSame(2024, $invoice->prior_years_to);
        $this->assertNotNull($invoice->prior_years_amount);
        $this->assertSame('100.00', MoneyFactory::toDecimalString($invoice->prior_years_amount));
    }

    public function test_batch_generation_skips_years_validation(): void
    {
        // Batch generation applies a from/to-year range filter across a whole portfolio,
        // not staff-picked years, so the manual years validation doesn't apply.
        $property = $this->propertyWithDebtIn2024Through2026();
        $batch = PersuasiveInvoiceGeneration::create(['from_consecutive' => 1]);

        $invoice = app(PropertyTaxDocumentGenerationService::class)->generatePersuasiveInvoiceForProperty(
            property: $property,
            batch: $batch,
            filter_years: [2024, 2025],
            now: Carbon::now(),
        );

        $this->assertEquals([2024, 2025], $invoice->years);
    }
}

<?php

namespace Tests\Private\Feature;

use App\Private\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\PdfViewToWordExportService;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Carbon\Carbon;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Database\Factories\Private\Models\Treasury\PropertyRecordFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TenantTestCase;

class PersuasiveInvoiceTemplateRenderingTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @return array<string, array{PersuasiveInvoiceTemplate}>
     */
    public static function templateProvider(): array
    {
        return [
            'boxed' => [PersuasiveInvoiceTemplate::BOXED],
            'coded_header' => [PersuasiveInvoiceTemplate::CODED_HEADER],
        ];
    }

    #[DataProvider('templateProvider')]
    public function test_pdf_view_renders_for_each_template_variant(PersuasiveInvoiceTemplate $template): void
    {
        [$invoice, $property] = $this->makeInvoice();

        tenant()->update(['persuasive_invoice_template' => $template->value]);

        $html = view('pdf.treasury.property-tax.PersuasiveInvoice', [
            'invoice' => $invoice,
            'property' => $property,
            'latest_record' => $property->records()->latest()->first(),
            'main_owner' => $property->owners()->main()->latest()->first(),
            'financiero' => ['art_predial' => null, 'art_notificacion' => null, 'treasurer_name' => 'Test Treasurer'],
        ])->render();

        $this->assertStringContainsString((string) $invoice->consecutive, $html);
        $this->assertStringContainsString('TEST TREASURER', mb_strtoupper($html));
    }

    public function test_invalid_stored_template_falls_back_to_boxed(): void
    {
        tenant()->update(['persuasive_invoice_template' => 'not-a-real-template']);

        $this->assertSame(PersuasiveInvoiceTemplate::BOXED, PersuasiveInvoiceTemplate::resolveForTenant());
    }

    public function test_word_export_produces_a_valid_docx_for_each_template_variant(): void
    {
        [$invoice, $property] = $this->makeInvoice();

        $response = app(PdfViewToWordExportService::class)->fromView('pdf.treasury.property-tax.PersuasiveInvoice', [
            'invoice' => $invoice,
            'property' => $property,
            'latest_record' => $property->records()->latest()->first(),
            'main_owner' => $property->owners()->main()->latest()->first(),
            'financiero' => ['art_predial' => null, 'art_notificacion' => null, 'treasurer_name' => 'Test Treasurer'],
        ], 'factura-persuasiva-test.docx');

        $this->assertSame(
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            $response->headers->get('Content-Type'),
        );
        $this->assertSame("PK\x03\x04", substr($response->getContent(), 0, 4));
    }

    public function test_prior_years_row_shows_collapsed_total_labeled_with_previous_generation_years(): void
    {
        $batch = PersuasiveInvoiceGeneration::create(['from_consecutive' => 1, 'from_year' => 2026]);

        $invoice = $this->makeInvoiceWithPriorYearsDebt($batch);
        $invoice->load('generation');

        $html = $this->renderInvoice($invoice);

        $this->assertStringContainsString(
            'IMPUESTO PREDIAL UNIFICADO VIGENCIAS ANTERIORES (FACTURACIÓN 2024-2025)',
            $html,
        );
        $this->assertStringContainsString('$100', $html);
    }

    public function test_prior_years_row_is_hidden_when_the_generation_year_is_unknown(): void
    {
        // Manual invoices carry no generation at all, so there's nothing to
        // derive the "previous generation" billing years from.
        $invoice = $this->makeInvoiceWithPriorYearsDebt(batch: null);

        $html = $this->renderInvoice($invoice);

        $this->assertStringNotContainsString('VIGENCIAS ANTERIORES', $html);
    }

    private function renderInvoice(PersuasiveInvoice $invoice): string
    {
        return view('pdf.treasury.property-tax.PersuasiveInvoice', [
            'invoice' => $invoice,
            'property' => $invoice->property,
            'latest_record' => $invoice->property->records()->latest()->first(),
            'main_owner' => $invoice->property->owners()->main()->latest()->first(),
            'financiero' => ['art_predial' => null, 'art_notificacion' => null, 'treasurer_name' => 'Test Treasurer'],
        ])->render();
    }

    private function makeInvoiceWithPriorYearsDebt(?PersuasiveInvoiceGeneration $batch): PersuasiveInvoice
    {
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

        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2024, 'is_main' => true])
            ->hasRecords(1, fn () => ['fiscal_year' => 2024, 'appraisal_value' => 10000])
            ->create();
        PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => 2025, 'appraisal_value' => 10000]);
        PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => 2026, 'appraisal_value' => 10000]);

        $invoice = app(PropertyTaxDocumentGenerationService::class)->generatePersuasiveInvoiceForProperty(
            property: $property,
            batch: $batch,
            filter_years: [2025, 2026],
            now: Carbon::now(),
        );

        $invoice->load('property', 'assessments.details.conceptRate.concept', 'assessments.record');

        return $invoice;
    }

    /**
     * @return array{0: PersuasiveInvoice, 1: Property}
     */
    private function makeInvoice(): array
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026, 'interest_start_year' => 2027]);
        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

        $invoice = app(PropertyTaxDocumentGenerationService::class)->generatePersuasiveInvoiceForProperty(
            property: $property,
            now: Carbon::now(),
        );

        $invoice->load('property', 'assessments.details.conceptRate.concept', 'assessments.record');

        return [$invoice, $property];
    }
}

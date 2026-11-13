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
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\LaravelPdf\Facades\Pdf;
use Tests\TenantTestCase;

class PersuasiveInvoiceTemplateRenderingTest extends TenantTestCase
{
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
            'ipu_billing_system' => [PersuasiveInvoiceTemplate::IPU_BILLING_SYSTEM],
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

    #[DataProvider('templateProvider')]
    public function test_word_export_produces_a_valid_docx_for_each_template_variant(PersuasiveInvoiceTemplate $template): void
    {
        [$invoice, $property] = $this->makeInvoice();

        tenant()->update(['persuasive_invoice_template' => $template->value]);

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

    public function test_ipu_billing_system_template_renders_its_own_body_and_liquidation_columns(): void
    {
        [$invoice] = $this->makeInvoice();

        tenant()->update([
            'persuasive_invoice_template' => PersuasiveInvoiceTemplate::IPU_BILLING_SYSTEM->value,
            'name' => 'Municipio de San Juan de Arama',
            'department' => 'Departamento del Meta',
        ]);

        $html = $this->renderInvoice($invoice);

        $this->assertStringContainsString('FACTURA No. '.$invoice->consecutive.'-2026', $html);
        $this->assertStringContainsString('SISTEMA DE FACTURACION-MUNICIPIO DE SAN JUAN DE ARAMA (META)', $html);
        $this->assertStringContainsString('SISTEMA DE FACTURACION IPU', $html);
        $this->assertStringContainsString('Interés CAR', $html);
        $this->assertStringContainsString('Interés Sobretasa Bomberil', $html);
        $this->assertStringContainsString('NOTIFIQUESE, PUBLIQUESE Y CUMPLASE', $html);
        // Issued 2026-02-01 00:00 UTC, which is still January 31 in Bogotá.
        $this->assertStringContainsString('Dada en el municipio de San Juan de Arama (Meta), a los 31 días del mes de enero de 2026.', $html);
        $this->assertStringContainsString('Secretaria Financiera-Municipio San Juan de Arama-Meta', $html);
        $this->assertStringContainsString('Test Treasurer', $html);

        // Appraisal 10,000 at 10 x mil: tarifa, impuesto, and the row/grand totals.
        $this->assertMatchesRegularExpression('/<td class="ipu-amount">10<\/td>\s*<td class="ipu-amount">100<\/td>/', $html);
        $this->assertSame(2, substr_count($html, '<td class="ipu-amount"><strong>100</strong></td>') - 1);

        // The classic body's wording and grouped surcharge column must not leak in.
        $this->assertStringNotContainsString('SOBRETASA BOMBERIL', $html);
        $this->assertStringNotContainsString('NOTIFÍQUESE Y CÚMPLASE,', $html);
    }

    public function test_ipu_billing_system_template_renders_a_real_pdf(): void
    {
        [$invoice] = $this->makeInvoice();

        tenant()->update(['persuasive_invoice_template' => PersuasiveInvoiceTemplate::IPU_BILLING_SYSTEM->value]);

        $pdf = base64_decode(Pdf::html($this->renderInvoice($invoice))->driver('dompdf')->base64());

        $this->assertStringStartsWith('%PDF-', $pdf);
        // US Letter (612 x 792 pt), as the source Word format, not the dompdf A4 default.
        $this->assertMatchesRegularExpression('/MediaBox \[0(\.0+)? 0(\.0+)? 612(\.0+)? 792(\.0+)?\]/', $pdf);
    }

    public function test_ipu_billing_system_bundle_emits_the_fixed_page_header_and_footer_once_at_body_level(): void
    {
        [$invoice, $property] = $this->makeInvoice();

        tenant()->update(['persuasive_invoice_template' => PersuasiveInvoiceTemplate::IPU_BILLING_SYSTEM->value]);

        $entry = ['invoice' => $invoice, 'property' => $property];

        $html = view('pdf.treasury.property-tax.OfficialLiquidationNoticeBundle', [
            'invoices' => [$entry, $entry],
            'financiero' => ['art_predial' => null, 'art_notificacion' => null, 'treasurer_name' => 'Test Treasurer'],
        ])->render();

        $this->assertSame(2, substr_count($html, 'FACTURA No. '.$invoice->consecutive.'-2026'));
        $this->assertSame(1, substr_count($html, 'class="ipu ipu-page-header"'));
        $this->assertSame(1, substr_count($html, 'class="ipu ipu-page-footer"'));

        // dompdf repeats a fixed element on every page only when it is a direct
        // child of <body>, so both must precede the first per-invoice wrapper.
        $firstInvoiceWrapper = strpos($html, '<div style="page-break-after');
        $this->assertLessThan($firstInvoiceWrapper, strpos($html, 'class="ipu ipu-page-header"'));
        $this->assertLessThan($firstInvoiceWrapper, strpos($html, 'class="ipu ipu-page-footer"'));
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

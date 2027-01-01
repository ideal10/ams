<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyOwner;
use App\Office\Models\Treasury\PropertyRecord;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Models\Treasury\PropertyTax\Concept;
use App\Office\Models\Treasury\PropertyTax\DocumentSetting;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Treasury\PdfViewToWordExportService;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Office\Support\Money\MoneyFactory;
use Carbon\Carbon;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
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

        $this->updateEntitySettings(['persuasive_invoice_template' => $template->value]);

        $html = view('pdf.treasury.property-tax.PersuasiveInvoice', [
            'invoice' => $invoice,
            'property' => $property,
            'latest_record' => $property->records()->latest()->first(),
            'main_owner' => $property->owners()->main()->latest()->first(),
            'documentSettings' => new DocumentSetting(['treasurer_name' => 'Test Treasurer']),
        ])->render();

        $this->assertStringContainsString((string) $invoice->consecutive, $html);
        // The IPU format prints its own signer instead of the Financiero treasurer.
        $expectedSigner = $template === PersuasiveInvoiceTemplate::IPU_BILLING_SYSTEM ? 'DIANA MILENA CELIS HERNANDEZ' : 'TEST TREASURER';
        $this->assertStringContainsString($expectedSigner, mb_strtoupper($html));
    }

    /**
     * @return array<string, array{PersuasiveInvoiceTemplate}>
     */
    public static function legalTextTemplateProvider(): array
    {
        return [
            'boxed' => [PersuasiveInvoiceTemplate::BOXED],
            'coded_header' => [PersuasiveInvoiceTemplate::CODED_HEADER],
        ];
    }

    #[DataProvider('legalTextTemplateProvider')]
    public function test_configured_legal_texts_fill_their_paragraphs(PersuasiveInvoiceTemplate $template): void
    {
        $settings = new DocumentSetting([
            'legal_basis_text' => 'Acuerdo 015 de 2016',
            'appeal_text' => 'los artículos 720 y siguientes del Estatuto Tributario',
            'notification_text' => 'artículo 565 del Estatuto Tributario',
        ]);

        $html = $this->renderWithSettings($template, $settings);

        // The settings form previews each text between these same fragments.
        foreach (DocumentSetting::PERSUASIVE_INVOICE_TEXT_CONTEXT as $field => [$before, $after]) {
            $this->assertStringContainsString($before.e($settings->{$field}).$after, $html);
        }

        $this->assertStringNotContainsString('background-color: #ffff00', $html);
    }

    #[DataProvider('legalTextTemplateProvider')]
    public function test_missing_legal_texts_print_their_uppercase_label_highlighted(PersuasiveInvoiceTemplate $template): void
    {
        $html = $this->renderWithSettings($template, new DocumentSetting(['legal_basis_text' => 'Acuerdo 015 de 2016']));

        $this->assertStringContainsString('<span style="background-color: #ffff00;">FUNDAMENTO DEL RECURSO</span>', $html);
        $this->assertStringContainsString('<span style="background-color: #ffff00;">FUNDAMENTO DE LA NOTIFICACIÓN</span>', $html);
        $this->assertStringNotContainsString('FUNDAMENTO LEGAL', $html);
    }

    public function test_the_opening_line_names_the_entity_by_default(): void
    {
        $this->updateEntitySettings(['entity' => 'Secretaría de Hacienda']);

        $html = $this->renderWithSettings(PersuasiveInvoiceTemplate::BOXED, new DocumentSetting(['treasurer_title' => 'Tesorera Municipal']));

        $this->assertStringContainsString('La Secretaría de Hacienda del '.e(tenant()->name).', en uso de sus facultades', $html);
    }

    public function test_the_opening_line_can_name_the_treasurer_title_instead(): void
    {
        $this->updateEntitySettings(['entity' => 'Secretaría de Hacienda']);

        $html = $this->renderWithSettings(PersuasiveInvoiceTemplate::BOXED, new DocumentSetting([
            'treasurer_title' => 'Tesorera Municipal',
            'treasurer_title_article' => 'La',
            'issuer_uses_treasurer_title' => true,
        ]));

        $this->assertStringContainsString('La Tesorera Municipal del '.e(tenant()->name).', en uso de sus facultades', $html);
        $this->assertStringNotContainsString('La Secretaría de Hacienda del', $html);
    }

    public function test_the_opening_line_article_defaults_to_el(): void
    {
        $html = $this->renderWithSettings(PersuasiveInvoiceTemplate::BOXED, new DocumentSetting([
            'treasurer_title' => 'Tesorero Municipal',
            'issuer_uses_treasurer_title' => true,
        ]));

        $this->assertStringContainsString('El Tesorero Municipal del '.e(tenant()->name).', en uso de sus facultades', $html);
    }

    public function test_the_opening_line_uses_the_article_chosen_in_the_settings(): void
    {
        $html = $this->renderWithSettings(PersuasiveInvoiceTemplate::BOXED, new DocumentSetting([
            'treasurer_title' => 'Tesorera Municipal',
            'treasurer_title_article' => 'La',
            'issuer_uses_treasurer_title' => true,
        ]));

        $this->assertStringContainsString('La Tesorera Municipal del', $html);
    }

    public function test_the_article_is_ignored_while_the_opening_line_names_the_entity(): void
    {
        $this->updateEntitySettings(['entity' => 'Secretaría de Hacienda']);

        $html = $this->renderWithSettings(PersuasiveInvoiceTemplate::BOXED, new DocumentSetting([
            'treasurer_title' => 'Tesorero Municipal',
            'treasurer_title_article' => 'El',
        ]));

        $this->assertStringContainsString('La Secretaría de Hacienda del', $html);
    }

    public function test_the_opening_line_highlights_a_missing_treasurer_title(): void
    {
        $html = $this->renderWithSettings(PersuasiveInvoiceTemplate::BOXED, new DocumentSetting(['issuer_uses_treasurer_title' => true]));

        $this->assertStringContainsString('El <span style="background-color: #ffff00;">CARGO DEL TESORERO</span> del', $html);
    }

    private function renderWithSettings(PersuasiveInvoiceTemplate $template, DocumentSetting $settings): string
    {
        [$invoice, $property] = $this->makeInvoice();

        $this->updateEntitySettings(['persuasive_invoice_template' => $template->value]);

        return view('pdf.treasury.property-tax.PersuasiveInvoice', [
            'invoice' => $invoice,
            'property' => $property,
            'latest_record' => $property->records()->latest()->first(),
            'main_owner' => $property->owners()->main()->latest()->first(),
            'documentSettings' => $settings,
        ])->render();
    }

    public function test_invalid_stored_template_falls_back_to_boxed(): void
    {
        $this->updateEntitySettings(['persuasive_invoice_template' => 'not-a-real-template']);

        $this->assertSame(PersuasiveInvoiceTemplate::BOXED, PersuasiveInvoiceTemplate::resolveForTenant());
    }

    #[DataProvider('templateProvider')]
    public function test_word_export_produces_a_valid_docx_for_each_template_variant(PersuasiveInvoiceTemplate $template): void
    {
        [$invoice, $property] = $this->makeInvoice();

        $this->updateEntitySettings(['persuasive_invoice_template' => $template->value]);

        $response = app(PdfViewToWordExportService::class)->fromView('pdf.treasury.property-tax.PersuasiveInvoice', [
            'invoice' => $invoice,
            'property' => $property,
            'latest_record' => $property->records()->latest()->first(),
            'main_owner' => $property->owners()->main()->latest()->first(),
            'documentSettings' => new DocumentSetting(['treasurer_name' => 'Test Treasurer']),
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

        tenant()->update(['name' => 'Municipio de San Juan de Arama']);
        $this->updateEntitySettings([
            'persuasive_invoice_template' => PersuasiveInvoiceTemplate::IPU_BILLING_SYSTEM->value,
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
        $this->assertStringContainsString('<p class="ipu-title">DIANA MILENA CELIS HERNANDEZ</p>', $html);

        // Appraisal 10,000 at 10 x mil: tarifa, impuesto, and the row/grand totals.
        $this->assertMatchesRegularExpression('/<td class="ipu-amount">10<\/td>\s*<td class="ipu-amount">100<\/td>/', $html);
        $this->assertSame(2, substr_count($html, '<td class="ipu-amount"><strong>100</strong></td>') - 1);

        // The classic body's wording and grouped surcharge column must not leak in.
        $this->assertStringNotContainsString('SOBRETASA BOMBERIL', $html);
        $this->assertStringNotContainsString('NOTIFÍQUESE Y CÚMPLASE,', $html);

        // The sign-off table's signers are literal text of the format.
        $this->assertStringContainsString('<td>Adriana María Rodriguez P.</td>', $html);
        $this->assertStringContainsString('<td>O.P.S No 116 de 2026</td>', $html);
        $this->assertStringContainsString('<td>Diana Milena Celis Hernández</td>', $html);
    }

    public function test_ipu_billing_system_template_fits_the_word_samples_data_on_one_page(): void
    {
        tenant()->update(['name' => 'Municipio de San Juan de Arama']);
        $this->updateEntitySettings([
            'persuasive_invoice_template' => PersuasiveInvoiceTemplate::IPU_BILLING_SYSTEM->value,
            'department' => 'Departamento del Meta',
            'identification_number' => '800098205-6',
            'address' => 'Carrera 9 No 11-25-35, Barrio el Centro',
            'website' => 'https://www.sanjuandearama-meta.gov.co/',
            'email' => 'alcaldia@sanjuandearama-meta.gov.co',
        ]);

        $html = view('pdf.treasury.property-tax.PersuasiveInvoice', $this->wordSampleInvoice())->render();
        $pdf = base64_decode(Pdf::html($html)->driver('dompdf')->base64());

        $this->assertMatchesRegularExpression('#/Type /Pages\s+/Kids \[[^\]]*\]\s+/Count 1\b#', $pdf);
    }

    public function test_ipu_billing_system_template_renders_a_real_pdf(): void
    {
        [$invoice] = $this->makeInvoice();

        $this->updateEntitySettings(['persuasive_invoice_template' => PersuasiveInvoiceTemplate::IPU_BILLING_SYSTEM->value]);

        $pdf = base64_decode(Pdf::html($this->renderInvoice($invoice))->driver('dompdf')->base64());

        $this->assertStringStartsWith('%PDF-', $pdf);
        // US Letter (612 x 792 pt), as the source Word format, not the dompdf A4 default.
        $this->assertMatchesRegularExpression('/MediaBox \[0(\.0+)? 0(\.0+)? 612(\.0+)? 792(\.0+)?\]/', $pdf);
        // The bundled Arial Narrow stand-in is embedded, not replaced by dompdf's Helvetica fallback.
        $this->assertMatchesRegularExpression('#/BaseFont /[A-Z]{6}\+NimbusSansNarrow-Regular#', $pdf);
        $this->assertMatchesRegularExpression('#/BaseFont /[A-Z]{6}\+NimbusSansNarrow-Bold#', $pdf);
    }

    public function test_ipu_billing_system_bundle_emits_the_fixed_page_header_and_footer_once_at_body_level(): void
    {
        [$invoice, $property] = $this->makeInvoice();

        $this->updateEntitySettings(['persuasive_invoice_template' => PersuasiveInvoiceTemplate::IPU_BILLING_SYSTEM->value]);

        $entry = ['invoice' => $invoice, 'property' => $property];

        $html = view('pdf.treasury.property-tax.OfficialLiquidationNoticeBundle', [
            'invoices' => [$entry, $entry],
            'documentSettings' => new DocumentSetting(['treasurer_name' => 'Test Treasurer']),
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

    public function test_ipu_billing_system_template_lists_every_owner_of_the_main_owners_year(): void
    {
        [$invoice, $property] = $this->makeInvoice();
        $this->addCoOwners($property);

        $this->updateEntitySettings(['persuasive_invoice_template' => PersuasiveInvoiceTemplate::IPU_BILLING_SYSTEM->value]);

        $mainOwner = $property->owners()->mainAsOf(2026)->first();

        $html = view('pdf.treasury.property-tax.PersuasiveInvoice', [
            'invoice' => $invoice,
            'property' => $property,
            'main_owner' => $mainOwner,
            'documentSettings' => new DocumentSetting,
        ])->render();

        $this->assertStringContainsString('No.<strong>'.e($mainOwner->identification_number).'</strong> y OTROS y/o actual propietario', $html);

        // The main owner keeps the labelled first row; co-owners follow once each.
        $this->assertStringContainsString('<strong>SUJETO PASIVO Y/O RESPONSABLE</strong><br>'.e($mainOwner->name).'</td>', $html);
        $this->assertSame(1, substr_count($html, '<td>ANA CO-OWNER</td>'));
        $this->assertStringContainsString('<td class="ipu-indented">111222333</td>', $html);
        $this->assertSame(1, substr_count($html, '<td>LUIS CO-OWNER</td>'));
        $this->assertStringContainsString('<td class="ipu-indented">444555666</td>', $html);
        $this->assertLessThan(strpos($html, 'LUIS CO-OWNER'), strpos($html, 'ANA CO-OWNER'));

        // Owners of other fiscal years are not part of this invoice.
        $this->assertStringNotContainsString('FORMER OWNER', $html);
    }

    public function test_ipu_billing_system_template_with_a_single_owner_omits_y_otros(): void
    {
        [$invoice] = $this->makeInvoice();

        $this->updateEntitySettings(['persuasive_invoice_template' => PersuasiveInvoiceTemplate::IPU_BILLING_SYSTEM->value]);

        $html = $this->renderInvoice($invoice);

        $this->assertStringNotContainsString('y OTROS', $html);
        $this->assertSame(1, substr_count($html, '<strong>SUJETO PASIVO Y/O RESPONSABLE</strong>'));
    }

    public function test_ipu_billing_system_bundle_lists_every_owner(): void
    {
        [$invoice, $property] = $this->makeInvoice();
        $this->addCoOwners($property);

        $this->updateEntitySettings(['persuasive_invoice_template' => PersuasiveInvoiceTemplate::IPU_BILLING_SYSTEM->value]);

        $html = view('pdf.treasury.property-tax.OfficialLiquidationNoticeBundle', [
            'invoices' => [['invoice' => $invoice, 'property' => $property]],
            'documentSettings' => new DocumentSetting,
        ])->render();

        $this->assertStringContainsString(' y OTROS y/o actual propietario', $html);
        $this->assertStringContainsString('<td>ANA CO-OWNER</td>', $html);
        $this->assertStringContainsString('<td>LUIS CO-OWNER</td>', $html);
    }

    public function test_prior_years_row_shows_collapsed_total_labeled_as_previous_billing_portfolio(): void
    {
        $batch = PersuasiveInvoiceGeneration::create(['from_consecutive' => 1, 'from_year' => 2026]);

        $invoice = $this->makeInvoiceWithPriorYearsDebt($batch);
        $invoice->load('generation');

        $html = $this->renderInvoice($invoice);

        $this->assertStringContainsString('CARTERA FACTURACIONES ANTERIORES', $html);
        $this->assertStringContainsString('$100', $html);
    }

    public function test_prior_years_row_shows_without_a_generation_year(): void
    {
        // Manual invoices carry no generation; the row's label cites no years,
        // so the collapsed total still prints.
        $invoice = $this->makeInvoiceWithPriorYearsDebt(batch: null);

        $html = $this->renderInvoice($invoice);

        $this->assertStringContainsString('CARTERA FACTURACIONES ANTERIORES', $html);
        $this->assertStringContainsString('$100', $html);
    }

    public function test_ipu_prior_years_row_shows_without_a_generation_year(): void
    {
        $this->updateEntitySettings(['persuasive_invoice_template' => PersuasiveInvoiceTemplate::IPU_BILLING_SYSTEM->value]);
        $data = $this->wordSampleInvoice();
        $data['invoice']->prior_years_amount = MoneyFactory::fromDecimalString('1234567');

        $html = view('pdf.treasury.property-tax.PersuasiveInvoice', [
            ...$data,
            'documentSettings' => new DocumentSetting,
        ])->render();

        $this->assertStringContainsString('<strong>IMPUESTO PREDIAL UNIFICADO VIGENCIAS ANTERIORES</strong>', $html);
        $this->assertStringContainsString('1,234,567', $html);
    }

    public function test_ipu_prior_years_row_cites_the_previous_billing_years_of_the_generation(): void
    {
        $this->updateEntitySettings(['persuasive_invoice_template' => PersuasiveInvoiceTemplate::IPU_BILLING_SYSTEM->value]);
        $data = $this->wordSampleInvoice();
        $data['invoice']->prior_years_amount = MoneyFactory::fromDecimalString('1234567');
        $data['invoice']->setRelation('generation', new PersuasiveInvoiceGeneration(['from_year' => 2026]));

        $html = view('pdf.treasury.property-tax.PersuasiveInvoice', [
            ...$data,
            'documentSettings' => new DocumentSetting,
        ])->render();

        $this->assertStringContainsString('IMPUESTO PREDIAL UNIFICADO VIGENCIAS ANTERIORES (FACTURACIÓN 2024-2025)', $html);
    }

    /**
     * The data printed in the municipality's "MODELO FACTURA IPU" Word sample:
     * one owner and six fiscal years, built in memory.
     *
     * @return array{invoice: PersuasiveInvoice, property: Property, latest_record: PropertyRecord, main_owner: PropertyOwner}
     */
    private function wordSampleInvoice(): array
    {
        $money = static fn (int $amount) => MoneyFactory::fromDecimalString((string) $amount);
        $rows = [
            // [year, appraisal, tax, tax interest, CAR, CAR interest, fire, fire interest, total]
            [2019, 1873057000, 29968912, 42118112, 2809586, 1873057, 1873057, 1873057, 80718241],
            [2020, 1929249000, 30867984, 36085854, 2893874, 1929249, 1929249, 1929249, 75160010],
            [2021, 1987126000, 31794016, 28258799, 2980689, 1987126, 1987126, 1987126, 67669892],
            [2022, 2046740000, 32747840, 20648050, 3070110, 2046740, 2046740, 2046740, 60448495],
            [2024, 10189440000, 67460544, 4726109, 6324426, 4216284, 4216284, 4216284, 83170436],
            [2025, 10189440000, 67460544, 4726109, 6324426, 4216284, 4216284, 4216284, 83170436],
        ];

        $detail = static function (string $type, int $net, int $interest) use ($money): AssessmentDetail {
            $detail = new AssessmentDetail;
            $detail->type = $type;
            $detail->value = $money($net);
            $detail->net_value = $money($net);
            $detail->interest = $money($interest);
            $detail->setRelation('conceptRate', null);

            return $detail;
        };

        $assessments = collect($rows)->map(function (array $row) use ($money, $detail): Assessment {
            $record = new PropertyRecord;
            $record->appraisal_value = $money($row[1]);
            $record->rate_per_mille = $row[0] >= 2024 ? 6.6 : 16;

            $assessment = new Assessment;
            $assessment->fiscal_year = $row[0];
            $assessment->total = $money($row[8]);
            $assessment->setRelation('record', $record);
            $assessment->setRelation('details', collect([
                $detail('property', $row[2], $row[3]),
                $detail('environmental', $row[4], $row[5]),
                $detail('fire_department', $row[6], $row[7]),
            ]));

            return $assessment;
        });

        $invoice = new PersuasiveInvoice;
        $invoice->consecutive = 1;
        $invoice->amount = $money(560444292);
        $invoice->created_at = Carbon::parse('2026-08-16 15:00:00');
        $invoice->setRelation('assessments', $assessments);
        $invoice->setRelation('generation', null);

        $property = new Property;
        $property->cadastral_code = '0100000000630003000000000';
        $property->registration_number = '236-3456';

        $latestRecord = new PropertyRecord;
        $latestRecord->address = 'CRA 20 30 45';

        $mainOwner = new PropertyOwner;
        $mainOwner->name = 'FLOR MARINA GONZALEZ DE PEÑA';
        $mainOwner->identification_number = '40568765';

        return [
            'invoice' => $invoice,
            'property' => $property,
            'latest_record' => $latestRecord,
            'main_owner' => $mainOwner,
        ];
    }

    /**
     * Two 2026 co-owners (one also listed twice under the same identification
     * number) next to the main owner from makeInvoice(), plus a 2025 owner.
     */
    private function addCoOwners(Property $property): void
    {
        $property->owners()->update(['order' => 1]);
        $property->owners()->createMany([
            ['fiscal_year' => 2026, 'name' => 'ANA CO-OWNER', 'identification_type' => 'cc', 'identification_number' => '111222333', 'order' => 2, 'is_main' => false],
            ['fiscal_year' => 2026, 'name' => 'ANA CO-OWNER', 'identification_type' => 'cc', 'identification_number' => '111222333', 'order' => 3, 'is_main' => false],
            ['fiscal_year' => 2026, 'name' => 'LUIS CO-OWNER', 'identification_type' => 'cc', 'identification_number' => '444555666', 'order' => 4, 'is_main' => false],
            ['fiscal_year' => 2025, 'name' => 'FORMER OWNER', 'identification_type' => 'cc', 'identification_number' => '777888999', 'order' => 1, 'is_main' => true],
        ]);
    }

    public function test_an_invoice_issued_late_at_night_carries_the_day_and_year_in_bogota(): void
    {
        [$invoice] = $this->makeInvoice();
        // 23:30 in Bogotá on December 31st, already next year in UTC.
        $invoice->forceFill(['created_at' => Carbon::parse('2027-01-01 04:30:00')])->save();

        $html = $this->renderInvoice($invoice);

        $this->assertStringContainsString('(31) días de diciembre del (2026)', $html);
        $this->assertStringNotContainsString('2027', $html);

        tenancy()->initialize($this->tenant);
    }

    private function renderInvoice(PersuasiveInvoice $invoice): string
    {
        return view('pdf.treasury.property-tax.PersuasiveInvoice', [
            'invoice' => $invoice,
            'property' => $invoice->property,
            'latest_record' => $invoice->property->records()->latest()->first(),
            'main_owner' => $invoice->property->owners()->main()->latest()->first(),
            'documentSettings' => new DocumentSetting(['treasurer_name' => 'Test Treasurer']),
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

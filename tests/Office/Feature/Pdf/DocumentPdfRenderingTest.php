<?php

namespace Tests\Office\Feature\Pdf;

use App\Office\Enums\Treasury\PropertyTax\ExemptionKind;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\InterestRate;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\ClearanceCertificate;
use App\Office\Models\Treasury\PropertyTax\Concept;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Carbon\Carbon;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
use Database\Factories\Office\Models\Treasury\PropertyTax\DocumentSettingFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TenantTestCase;

/**
 * Renders every Treasury PDF document (persuasive invoices excepted) through
 * its download route with realistic data: several fiscal years with interest
 * and surcharges, several owners, long texts.
 *
 * Set PDF_PREVIEW_DIR to also keep the rendered PDFs for visual review:
 *
 *     PDF_PREVIEW_DIR=storage/app/pdf-previews php artisan test --filter=DocumentPdfRenderingTest
 */
class DocumentPdfRenderingTest extends TenantTestCase
{
    private OfficeUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-08-14 20:30:00'));

        tenant()->forceFill([
            'name' => 'Municipio de San Martín de los Llanos',
            'entity' => 'Secretaría de Hacienda Municipal',
            'department' => 'Meta',
            'identification_number' => '892000501-4',
            'address' => 'Carrera 6 No. 5-40, Palacio Municipal',
            'phone_number' => '(608) 678 1234',
            'email' => 'hacienda@sanmartin-meta.gov.co',
            'website' => 'www.sanmartin-meta.gov.co',
        ])->save();

        Storage::disk('local')->putFileAs('private', UploadedFile::fake()->image('logo.png', 160, 160), 'logo.png');
        DocumentSettingFactory::new()->create();

        $this->user = OfficeUserFactory::new()->create(['name' => 'María José Pérez']);
    }

    public function test_invoice(): void
    {
        $property = $this->billableProperty(range(2014, 2026));
        $invoice = $this->documents()->generateAndPersistInvoiceForProperty(property: $property, now: now());

        $this->assertPdf('01-factura-predial', $this->officeGet('properties.invoices.download', [$property, $invoice]));
    }

    public function test_invoice_spanning_several_pages(): void
    {
        $property = $this->billableProperty(range(1994, 2026));
        $invoice = $this->documents()->generateAndPersistInvoiceForProperty(property: $property, now: now());

        $this->assertPdf('02-factura-predial-varias-paginas', $this->officeGet('properties.invoices.download', [$property, $invoice]));
    }

    public function test_invoice_carries_the_last_vigencias_to_the_page_of_the_stubs(): void
    {
        $property = $this->billableProperty(range(1994, 2026));
        $invoice = $this->documents()->generateAndPersistInvoiceForProperty(property: $property, now: now());
        $invoice->load('assessments.details.conceptRate.concept', 'assessments.record');

        $html = view('pdf.treasury.property-tax.partials.invoice-content', [
            'invoice' => $invoice,
            'property' => $property,
        ])->render();

        [$firstPage, $lastPage] = explode('Liquidación (continuación)', $html);

        $this->assertStringContainsString('<td class="doc-center">1999</td>', $firstPage);
        $this->assertStringNotContainsString('<td class="doc-center">1998</td>', $firstPage);
        $this->assertSame(5, preg_match_all('/<td class="doc-center">(199[4-8])<\/td>/', $lastPage));
        $this->assertStringContainsString('Valor a pagar', $lastPage);
    }

    public function test_invoice_keeps_seventeen_vigencias_and_the_total_on_the_page_of_the_stubs(): void
    {
        $html = $this->renderInvoiceContent(range(2010, 2026));

        $this->assertStringNotContainsString('Liquidación (continuación)', $html);
        $this->assertStringContainsString('Valor a pagar', $html);
    }

    public function test_invoice_moves_the_eighteenth_vigencia_off_the_page_of_the_stubs_to_leave_room_for_the_total(): void
    {
        [$firstPage, $lastPage] = explode('Liquidación (continuación)', $this->renderInvoiceContent(range(2009, 2026)));

        $this->assertSame(13, preg_match_all('/<td class="doc-center">(20\d\d)<\/td>/', $firstPage));
        $this->assertSame(5, preg_match_all('/<td class="doc-center">(20\d\d)<\/td>/', $lastPage));
        $this->assertStringNotContainsString('Valor a pagar', $firstPage);
        $this->assertStringContainsString('Valor a pagar', $lastPage);
    }

    public function test_public_invoice(): void
    {
        $property = $this->billableProperty([2025, 2026]);
        $invoice = $this->documents()->generateAndPersistInvoiceForProperty(property: $property, now: now());

        $this->assertPdf('03-factura-predial-publica', $this->get(route('counter.property-tax.invoice.download', [$property, $invoice], false)));
    }

    public function test_account_statement(): void
    {
        $property = $this->billableProperty(range(2012, 2026), owners: 3);
        $statement = $this->documents()->generateAndPersistAccountStatementForProperty(property: $property, now: now());

        $this->assertPdf('04-estado-de-cuenta', $this->officeGet('properties.account_statements.download', [$property, $statement]));
    }

    public function test_authorized_invoice(): void
    {
        [$property, $statement] = $this->propertyWithStatement(range(2019, 2026));
        $authorized = AuthorizedInvoice::create([
            'property_id' => $property->id,
            'account_statement_id' => $statement->id,
            'consecutive' => 18,
            'amount' => $this->assessmentsTotal($statement),
            'years' => $statement->years,
            'due_date' => now()->addDays(30),
        ]);
        $authorized->assessments()->attach($statement->assessments);

        $this->assertPdf('05-factura-autorizada', $this->officeGet('properties.authorized_invoices.download', [$property, $authorized]));
    }

    public function test_authorized_invoice_embeds_its_barcode_as_a_data_uri(): void
    {
        [$property, $statement] = $this->propertyWithStatement([2026]);
        $authorized = AuthorizedInvoice::create([
            'property_id' => $property->id,
            'account_statement_id' => $statement->id,
            'consecutive' => 19,
            'amount' => $this->assessmentsTotal($statement),
            'years' => $statement->years,
            'due_date' => now()->addDays(30),
            'barcode_string' => '(415)7709998000018(8020)000019',
            'barcode_bytes' => '41577099980000188020000019',
        ]);

        $html = view('pdf.treasury.property-tax.AuthorizedInvoice', [
            'property' => $property,
            'authorizedInvoice' => $authorized,
            'latest_record' => null,
            'main_owner' => null,
        ])->render();

        $this->assertMatchesRegularExpression('/<img src="data:image\/png;base64,[A-Za-z0-9+\/=]+"[^>]*alt="barcode"/', $html);
    }

    public function test_agreement_and_installment(): void
    {
        [$property, $statement] = $this->propertyWithStatement(range(2018, 2026));
        $agreement = Agreement::create([
            'property_id' => $property->id,
            'account_statement_id' => $statement->id,
            'consecutive' => 7,
            'total_amount' => 1200000,
            'years' => $statement->years,
            'agreed_at' => now(),
        ]);

        foreach (range(1, 12) as $number) {
            $agreement->installments()->create([
                'number' => $number,
                'due_date' => now()->startOfMonth()->addMonths($number),
                'amount' => 100000,
                'paid_at' => $number <= 3 ? now()->subMonths(4 - $number) : null,
            ]);
        }

        $this->assertPdf('06-acuerdo-de-pago', $this->officeGet('properties.agreements.download', [$property, $agreement]));
        $this->assertPdf('07-cuota-acuerdo-de-pago', $this->officeGet('properties.agreements.installments.download', [$property, $agreement, $agreement->installments()->where('number', 4)->first()]));
    }

    public function test_agreement_prints_installment_due_dates_on_their_calendar_day(): void
    {
        [$property, $statement] = $this->propertyWithStatement([2026]);
        $agreement = Agreement::create([
            'property_id' => $property->id,
            'account_statement_id' => $statement->id,
            'consecutive' => 8,
            'total_amount' => 100000,
            'years' => $statement->years,
            'agreed_at' => now(),
        ]);
        $agreement->installments()->create(['number' => 1, 'due_date' => '2026-09-15', 'amount' => 100000]);

        $html = view('pdf.treasury.property-tax.Agreement', [
            'property' => $property,
            'agreement' => $agreement->fresh('installments'),
            'latest_record' => null,
            'main_owner' => null,
        ])->render();

        $this->assertStringContainsString('15/09/2026', $html);
        $this->assertStringNotContainsString('14/09/2026', $html);
    }

    public function test_clearance_certificate(): void
    {
        $property = $this->billableProperty([2026], owners: 8);
        $certificate = ClearanceCertificate::create([
            'property_id' => $property->id,
            'consecutive' => 152,
            'valid_until' => now()->endOfYear(),
            'cash_receipt_number' => '4521',
            'purpose' => 'Trámite de escrituración y registro de compraventa ante la Notaría Única del Círculo de San Martín y la Oficina de Registro de Instrumentos Públicos.',
            'created_by' => $this->user->id,
            'ip' => '10.0.0.15',
        ]);

        $this->assertPdf('08-paz-y-salvo', $this->officeGet('properties.clearance_certificates.download', [$property, $certificate]));
    }

    public function test_public_clearance_certificate(): void
    {
        $property = $this->billableProperty([2026], owners: 2);
        $certificate = ClearanceCertificate::create([
            'property_id' => $property->id,
            'consecutive' => 153,
            'valid_until' => now()->endOfYear(),
            'created_by' => $this->user->id,
            'ip' => '10.0.0.15',
        ]);

        $this->assertPdf('08b-paz-y-salvo-publico', $this->get(route('counter.property-tax.clearance-certificate.download', [$property, $certificate], false)));
    }

    public function test_forgiveness(): void
    {
        [$property, $statement] = $this->propertyWithStatement(range(2010, 2020));
        $forgiveness = Forgiveness::create([
            'property_id' => $property->id,
            'consecutive' => 3,
            'amount' => $this->assessmentsTotal($statement),
            'document_filename' => 'resolucion-prescripcion-0031-2026.pdf',
            'created_by' => $this->user->id,
            'ip' => '10.0.0.15',
        ]);
        $forgiveness->assessments()->attach($statement->assessments);

        $this->assertPdf('09-prescripcion', $this->officeGet('properties.forgiveness.download', [$property, $forgiveness]));
    }

    public function test_exemption(): void
    {
        [$property, $statement] = $this->propertyWithStatement([2025, 2026]);
        $exemption = Exemption::create([
            'property_id' => $property->id,
            'kind' => ExemptionKind::EXONERATION,
            'consecutive' => 5,
            'amount' => $this->assessmentsTotal($statement),
            'document_filename' => 'acuerdo-concejo-012-2025.pdf',
            'created_by' => $this->user->id,
            'ip' => '10.0.0.15',
        ]);
        $exemption->assessments()->attach($statement->assessments);

        $this->assertPdf('10-exoneracion', $this->officeGet('properties.exemptions.download', [$property, $exemption]));
    }

    public function test_property_history(): void
    {
        $property = $this->billableProperty(range(2020, 2026));

        foreach ([now()->subYears(2), now()->subYear(), now()] as $at) {
            Carbon::setTestNow($at);
            $this->documents()->generateAndPersistInvoiceForProperty(property: $property, now: $at);
        }

        $this->assertPdf('11-historico-predial', $this->officeGet('properties.download', [$property]));
    }

    private function assessmentsTotal(AccountStatement $statement): string
    {
        return MoneyFactory::toDecimalString(
            $statement->assessments->reduce(fn ($carry, $assessment) => $carry->add($assessment->total), MoneyFactory::zero()),
        );
    }

    private function documents(): PropertyTaxDocumentGenerationService
    {
        return app(PropertyTaxDocumentGenerationService::class);
    }

    /**
     * @param  array<int, mixed>  $parameters
     */
    private function officeGet(string $route, array $parameters): TestResponse
    {
        return $this->actingAs($this->user, 'office')->get(route('office.treasury.'.$route, $parameters, false));
    }

    private function assertPdf(string $name, TestResponse $response): void
    {
        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');

        $content = (string) $response->getContent();
        $this->assertStringStartsWith('%PDF', $content);

        if ($directory = env('PDF_PREVIEW_DIR')) {
            $directory = str_starts_with($directory, '/') ? $directory : base_path($directory);

            if (! is_dir($directory)) {
                mkdir($directory, 0775, true);
            }

            file_put_contents("{$directory}/{$name}.pdf", $content);
        }
    }

    /**
     * @param  array<int>  $years
     * @return array{0: Property, 1: AccountStatement}
     */
    private function propertyWithStatement(array $years): array
    {
        $property = $this->billableProperty($years);
        $statement = $this->documents()->generateAndPersistAccountStatementForProperty(property: $property, now: now());

        return [$property, $statement->load('assessments')];
    }

    /**
     * A property with one record per year (growing appraisal), owners, and the
     * statute, concepts (predial with interest, bomberil, ambiental) and
     * monthly interest rates its liquidation needs.
     *
     * @param  array<int>  $years
     */
    /**
     * @param  list<int>  $years
     */
    private function renderInvoiceContent(array $years): string
    {
        $property = $this->billableProperty($years);
        $invoice = $this->documents()->generateAndPersistInvoiceForProperty(property: $property, now: now());
        $invoice->load('assessments.details.conceptRate.concept', 'assessments.record');

        return view('pdf.treasury.property-tax.partials.invoice-content', [
            'invoice' => $invoice,
            'property' => $property,
        ])->render();
    }

    private function billableProperty(array $years, int $owners = 1): Property
    {
        $property = PropertyFactory::new()->create([
            'cadastral_code' => '50689000100000012000'.fake()->unique()->numerify('#####'),
            'registration_number' => '236-'.fake()->numerify('#####'),
        ]);

        $names = ['GONZÁLEZ DE PEÑA FLOR MARINA', 'RODRÍGUEZ CASTRO JUAN CARLOS', 'MARTÍNEZ LÓPEZ ANA LUCÍA', 'PÉREZ GÓMEZ LUIS ALBERTO', 'HERRERA DÍAZ CLAUDIA PATRICIA', 'RAMÍREZ SUÁREZ JORGE ENRIQUE', 'TORRES VARGAS MARTHA CECILIA', 'MORENO RÍOS PEDRO PABLO'];

        foreach (range(1, $owners) as $order) {
            $property->owners()->create([
                'fiscal_year' => max($years),
                'is_main' => $order === 1,
                'order' => $order,
                'name' => $names[($order - 1) % count($names)],
                'identification_type' => 'cc',
                'identification_number' => (string) (40568765 + $order * 1111),
            ]);
        }

        foreach ($years as $index => $year) {
            PropertyRecordFactory::new()->create([
                'property_id' => $property->id,
                'fiscal_year' => $year,
                'appraisal_value' => 18500000 + $index * 1250000,
                'address' => 'VEREDA LA ESPERANZA LOTE 12 FINCA EL PORVENIR',
                'hectares' => 3,
                'square_meters' => 4250,
                'built_area' => 186,
            ]);
        }

        $statute = Statute::firstOrCreate(['name' => 'Estatuto de rentas'], ['applies_from_year' => 1990]);

        foreach (['property', 'fire_department', 'environmental'] as $type) {
            if (Concept::where('type', $type)->exists()) {
                continue;
            }

            $concept = Concept::create([
                'type' => $type,
                'has_incentive_discount' => false,
                'has_interest' => true,
                'has_interest_discount' => false,
                'statute_id' => $statute->id,
            ]);
            $concept->rates()->create(['value' => $type === 'property' ? 8 : 1.5, 'divisor' => 1000]);
        }

        foreach (range(min($years), (int) LocalDate::at()->year) as $year) {
            foreach (range(1, 12) as $month) {
                InterestRate::firstOrCreate(
                    ['applies_in_year' => $year, 'applies_in_month' => $month],
                    ['late_rate' => 27.5, 'current_rate' => 18.3],
                );
            }
        }

        return $property;
    }
}

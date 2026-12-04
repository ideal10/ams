<?php

namespace Tests\Private\Feature;

use App\Private\Jobs\Treasury\GenerateMassPersuasiveInvoiceDocuments;
use App\Private\Jobs\Treasury\GenerateMassPersuasiveInvoices;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Support\Facades\Process;
use Tests\TenantTestCase;

class PersuasiveInvoiceDocumentBundleTest extends TenantTestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_generation_job_creates_invoices_and_xlsx_but_no_pdfs(): void
    {
        $generation = $this->generateTwoInvoices();

        $this->assertEquals('completed', $generation->state);
        $this->assertNull($generation->documents_state);
        $this->assertNotNull($generation->folder);
        $this->assertEquals(2, PersuasiveInvoice::where('persuasive_invoice_generation_id', $generation->id)->count());

        $folder = storage_path('app/'.$generation->folder);

        $this->assertFileExists($folder.'/export.xlsx');
        $this->assertFileDoesNotExist($folder.'/bundle.pdf');
        $this->assertFileDoesNotExist($folder.'/bundle.zip');
        $this->assertFileDoesNotExist($folder.'/factura-persuasiva-1.pdf');
    }

    public function test_documents_job_generates_bundle_pdf_and_zip(): void
    {
        $generation = $this->generateTwoInvoices();

        (new GenerateMassPersuasiveInvoiceDocuments($generation))->handle();

        $generation->refresh();

        $this->assertEquals('completed', $generation->documents_state);
        $this->assertEquals(2, $generation->documents_processed_count);

        $folder = storage_path('app/'.$generation->folder);

        // Individual PDFs cleaned up after bundling
        $this->assertFileDoesNotExist($folder.'/factura-persuasiva-1.pdf');
        $this->assertFileDoesNotExist($folder.'/factura-persuasiva-2.pdf');

        $this->assertFileExists($folder.'/bundle.pdf');
        $this->assertTrue(Process::run(['qpdf', '--check', $folder.'/bundle.pdf'])->successful());
        $this->assertGreaterThanOrEqual(2, (int) Process::run(['qpdf', '--show-npages', $folder.'/bundle.pdf'])->output());
        $this->assertFileExists($folder.'/bundle.zip');
        $zip = new \ZipArchive;
        $zip->open($folder.'/bundle.zip');
        $this->assertEquals(2, $zip->numFiles);
        $zip->close();
    }

    public function test_documents_job_records_a_failed_invoice_without_aborting(): void
    {
        $generation = $this->generateTwoInvoices();

        // An invoice whose property is gone cannot be rendered.
        PersuasiveInvoice::where('persuasive_invoice_generation_id', $generation->id)
            ->where('consecutive', 1)
            ->update(['property_id' => null]);

        (new GenerateMassPersuasiveInvoiceDocuments($generation))->handle();

        $generation->refresh();

        $this->assertEquals('completed_with_errors', $generation->documents_state);
        $this->assertContains('error', array_column($generation->log_entries, 'type'));
        $this->assertFileExists(storage_path('app/'.$generation->folder.'/bundle.pdf'));
    }

    public function test_documents_job_failed_persists_state_and_exception(): void
    {
        $generation = PersuasiveInvoiceGeneration::create(['state' => 'completed']);

        (new GenerateMassPersuasiveInvoiceDocuments($generation))->failed(new \RuntimeException('boom'));

        $generation->refresh();
        $this->assertEquals('failed', $generation->documents_state);
        $this->assertEquals('boom', $generation->documents_exception);
        $this->assertEquals('completed', $generation->state);
    }

    public function test_documents_job_failed_explains_a_worker_that_died_mid_run(): void
    {
        $generation = $this->generateTwoInvoices();
        $generation->update(['documents_state' => 'processing', 'documents_processed_count' => 1]);

        (new GenerateMassPersuasiveInvoiceDocuments($generation))->failed(
            new MaxAttemptsExceededException('App\\Jobs\\Example has been attempted too many times.'),
        );

        $generation->refresh();
        $this->assertEquals('failed', $generation->documents_state);
        $this->assertStringContainsString('terminó abruptamente tras procesar 1 de 2 facturas', $generation->documents_exception);
        $this->assertStringNotContainsString('attempted too many times', $generation->documents_exception);
    }

    private function generateTwoInvoices(): PersuasiveInvoiceGeneration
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

        PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->count(2)
            ->create();

        $generation = PersuasiveInvoiceGeneration::create(['from_consecutive' => 1]);
        (new GenerateMassPersuasiveInvoices($generation))->handle(
            app(PropertyTaxDocumentGenerationService::class),
        );

        return $generation->refresh();
    }

    public function test_from_consecutive_sets_starting_persuasive_invoice_number(): void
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

        PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

        $generation = PersuasiveInvoiceGeneration::create(['from_consecutive' => 501]);
        (new GenerateMassPersuasiveInvoices($generation))->handle(
            app(PropertyTaxDocumentGenerationService::class),
        );

        $persuasiveInvoice = PersuasiveInvoice::where('persuasive_invoice_generation_id', $generation->id)->firstOrFail();
        $this->assertEquals(501, $persuasiveInvoice->consecutive);
    }

    public function test_persuasive_invoices_do_not_share_consecutive_with_regular_invoices(): void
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

        PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

        $generation = PersuasiveInvoiceGeneration::create([]);
        (new GenerateMassPersuasiveInvoices($generation))->handle(
            app(PropertyTaxDocumentGenerationService::class),
        );

        $persuasiveInvoice = PersuasiveInvoice::where('persuasive_invoice_generation_id', $generation->id)->firstOrFail();
        // Starts at 1 regardless of any existing regular Invoice records
        $this->assertEquals(1, $persuasiveInvoice->consecutive);
    }

    public function test_unexpected_per_property_failure_does_not_abort_the_batch(): void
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

        $properties = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->count(2)
            ->create();

        $failingPropertyId = $properties->first()->id;
        $realDocumentService = app(PropertyTaxDocumentGenerationService::class);

        $this->partialMock(PropertyTaxDocumentGenerationService::class, function ($mock) use ($realDocumentService, $failingPropertyId) {
            $mock->shouldReceive('generatePersuasiveInvoiceForProperty')
                ->andReturnUsing(function (
                    Property $property,
                    ?PersuasiveInvoiceGeneration $batch = null,
                    ?int $consecutive = null,
                    ?array $filter_years = null,
                    ?float $minimum_debt = null,
                    ?float $maximum_debt = null,
                    ?CarbonInterface $to = null,
                    ?CarbonInterface $now = null,
                    ?int $floor = null,
                ) use ($realDocumentService, $failingPropertyId) {
                    if ($property->id === $failingPropertyId) {
                        throw new \RuntimeException('Unexpected rendering failure');
                    }

                    return $realDocumentService->generatePersuasiveInvoiceForProperty(
                        property: $property,
                        batch: $batch,
                        consecutive: $consecutive,
                        filter_years: $filter_years,
                        minimum_debt: $minimum_debt,
                        maximum_debt: $maximum_debt,
                        to: $to,
                        now: $now,
                        floor: $floor,
                    );
                });
        });

        $generation = PersuasiveInvoiceGeneration::create(['from_consecutive' => 1]);
        (new GenerateMassPersuasiveInvoices($generation))->handle(
            app(PropertyTaxDocumentGenerationService::class),
        );

        $generation->refresh();

        // Batch reaches a terminal state with output preserved, instead of aborting wholesale.
        $this->assertEquals('completed_with_errors', $generation->state);
        $this->assertNotNull($generation->folder);
        $this->assertEquals(1, PersuasiveInvoice::where('persuasive_invoice_generation_id', $generation->id)->count());

        $errorEntries = array_filter($generation->log_entries, fn (array $entry) => $entry['type'] === 'error');
        $this->assertCount(1, $errorEntries);
        $this->assertSame('Unexpected rendering failure', array_values($errorEntries)[0]['message']);

        $this->assertFileExists(storage_path('app/'.$generation->folder).'/export.xlsx');
    }

    public function test_persuasive_invoice_created_at_matches_the_generation_created_at(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-01'));

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026, 'interest_start_year' => 2027]);
        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

        $generation = PersuasiveInvoiceGeneration::create(['from_consecutive' => 1]);

        // Simulate the job running later than the generation was created, as happens on a retry/regenerate.
        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        (new GenerateMassPersuasiveInvoices($generation))->handle(
            app(PropertyTaxDocumentGenerationService::class),
        );

        $persuasiveInvoice = PersuasiveInvoice::where('persuasive_invoice_generation_id', $generation->id)->firstOrFail();
        $this->assertTrue($persuasiveInvoice->created_at->equalTo($generation->created_at));
        $this->assertTrue($persuasiveInvoice->created_at->equalTo(Carbon::parse('2026-01-01')));
    }

    public function test_two_separate_generation_runs_never_produce_duplicate_consecutives(): void
    {
        // Regression test: before the consecutive numbering was made transactionally
        // auto-continuing, two separate generation runs both left at the default
        // from_consecutive (1) could each independently start their own property
        // loop from 1, producing duplicate consecutives across runs.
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

        PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->count(2)
            ->create();

        $documentService = app(PropertyTaxDocumentGenerationService::class);

        foreach (range(1, 2) as $run) {
            $generation = PersuasiveInvoiceGeneration::create(['from_consecutive' => 1]);
            (new GenerateMassPersuasiveInvoices($generation, Carbon::parse('2026-02-01')))
                ->handle($documentService);
        }

        $consecutives = PersuasiveInvoice::pluck('consecutive');
        $this->assertCount(4, $consecutives);
        $this->assertCount(4, $consecutives->unique(), 'Expected no duplicate consecutives across separate generation runs.');
    }
}

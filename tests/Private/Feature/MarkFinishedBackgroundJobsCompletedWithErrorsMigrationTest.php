<?php

namespace Tests\Private\Feature;

use App\Private\Models\Treasury\PropertyDataImportResult;
use App\Private\Models\Treasury\PropertyTax\MassAccountStatementGeneration;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class MarkFinishedBackgroundJobsCompletedWithErrorsMigrationTest extends TenantTestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/tenant/2026_10_30_154329_mark_finished_background_jobs_completed_with_errors.php');
    }

    private function import(string $status, bool $withErrorLine): PropertyDataImportResult
    {
        $import = PropertyDataImportResult::create(['type' => 'igac_r1', 'file' => 'x', 'filename' => 'x.txt']);
        $import->forceFill(['status' => $status])->save();
        $import->details()->create(['line' => 1, 'cadastral_code' => 'AAA111']);

        if ($withErrorLine) {
            $import->details()->create(['line' => 2, 'exception' => 'Longitud de línea inválida: 9']);
        }

        return $import;
    }

    public function test_completed_imports_with_error_lines_become_completed_with_errors(): void
    {
        $withErrors = $this->import('completed', withErrorLine: true);
        $clean = $this->import('completed', withErrorLine: false);
        $crashed = $this->import('failed', withErrorLine: true);

        $this->migration()->up();

        $this->assertSame('completed_with_errors', $withErrors->fresh()->status);
        $this->assertSame('completed', $clean->fresh()->status);
        $this->assertSame('failed', $crashed->fresh()->status);
    }

    public function test_failed_mass_generations_with_output_become_completed_with_errors(): void
    {
        $finishedStatement = MassAccountStatementGeneration::create(['state' => 'failed', 'path' => 'private/mass-account-statements/x.xlsx']);
        $crashedStatement = MassAccountStatementGeneration::create(['state' => 'failed']);
        $finishedInvoice = PersuasiveInvoiceGeneration::create(['state' => 'failed', 'folder' => 'persuasive-invoices/x']);
        $crashedInvoice = PersuasiveInvoiceGeneration::create(['state' => 'failed']);

        $this->migration()->up();

        $this->assertSame('completed_with_errors', $finishedStatement->fresh()->state);
        $this->assertSame('failed', $crashedStatement->fresh()->state);
        $this->assertSame('completed_with_errors', $finishedInvoice->fresh()->state);
        $this->assertSame('failed', $crashedInvoice->fresh()->state);
    }

    public function test_down_restores_the_previous_states(): void
    {
        $import = $this->import('completed', withErrorLine: true);
        $statement = MassAccountStatementGeneration::create(['state' => 'failed', 'path' => 'x.xlsx']);
        $invoice = PersuasiveInvoiceGeneration::create(['state' => 'failed', 'folder' => 'x']);

        $migration = $this->migration();
        $migration->up();
        $migration->down();

        $this->assertSame('completed', $import->fresh()->status);
        $this->assertSame('failed', $statement->fresh()->state);
        $this->assertSame('failed', $invoice->fresh()->state);
    }
}

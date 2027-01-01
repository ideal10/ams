<?php

namespace Tests\Bridge;

use App\Office\Models\HumanResources\PayrollSheet;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Services\Treasury\Financiero\Comparison\PastDataReport;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Group;
use Tests\Bridge\Support\MakesDocuments;

/**
 * The commands for when something fails, and what the payroll sheets ask.
 */
#[Group('bridge')]
class ToolsTest extends BridgeTestCase
{
    use MakesDocuments;

    public function test_a_booking_refused_is_looked_at_simulated_and_sent_again(): void
    {
        $invoice = $this->invoice();
        $this->payOnline($invoice);
        $this->financiero->books->exec("UPDATE dominios SET valor_final = '2099-01-01' WHERE nombre_dominio = 'PERMISO_MODIFICA_DOC'");
        $this->work();
        $posting = FinancieroPosting::query()->where('type', 'electronic_payment_voucher')->sole();
        $code = ['--tenant' => $this->tenant->id, '--code' => 'data.period_closed'];

        $doctor = $this->command('financiero:doctor', ['--tenant' => $this->tenant->id]);
        $this->assertStringContainsString('Contrato: Versión 1.', $doctor);
        $this->assertStringContainsString('Capacidades: Todas.', $doctor);
        $this->assertStringContainsString('Periodo: Hoy está cerrado para todos.', $doctor);
        $this->assertStringContainsString('Mensajes: 1 necesitan atención.', $doctor);
        $this->assertStringContainsString($posting->postable_id, $this->command('financiero:past-data-report'));
        $this->assertStringContainsString($posting->last_error, $this->command('financiero:replay', [...$code, '--dry-run' => true], exitCode: 1));

        $this->financiero->books->exec("UPDATE dominios SET valor_final = '2020-01-01' WHERE nombre_dominio = 'PERMISO_MODIFICA_DOC'");
        $simulated = $this->command('financiero:replay', [...$code, '--dry-run' => true]);
        $this->assertBooked([]);

        $this->command('financiero:replay', $code);
        $this->work();

        $this->assertBooked([$this->pesos($invoice->amount)]);
        $this->assertSame($this->balances(), $this->balancesOf($simulated), 'It was not booked as the simulation said.');
        $this->assertStringContainsString("{$this->tenant->id}: 0", $this->command('financiero:past-data-report'));
        $this->assertEverythingIsTold();
    }

    /** What went wrong before anybody was told, as the report on production would find it. */
    public function test_the_report_finds_what_the_two_sides_disagree_on(): void
    {
        $this->payOnline($this->invoice(7));
        $this->invoice(8);
        $this->invoice(9);
        $this->work();
        $this->assertArrayHasKey('receipt', $this->financiero->collect(9, now()->toDateString()));
        $this->travel(1)->days();
        $this->financiero->books->exec("UPDATE tesoliquidapredial SET estado = 'S' WHERE idpredial = 7");
        $this->financiero->books->exec('DELETE FROM tesoliquidapredial WHERE idpredial = 8');
        $this->financiero->books->exec("UPDATE comprobante_cab SET estado = '0' WHERE numerotipo = 1");

        $rows = collect(app(PastDataReport::class)->rows())->map(fn (array $row): array => [$row['section'], $row['document_type']])->all();

        $this->assertContains([PastDataReport::INVOICES_REOPENED, 'invoice'], $rows);
        $this->assertContains([PastDataReport::INVOICES_MISSING, 'invoice'], $rows);
        $this->assertContains([PastDataReport::REVERSED, 'electronic_payment'], $rows);
    }

    public function test_the_payroll_sheets_know_the_open_years_and_the_approved_payrolls(): void
    {
        $this->financiero->books->exec('CREATE TABLE IF NOT EXISTS admbloqueoanio (anio VARCHAR(4), bloqueado VARCHAR(1))');
        $this->financiero->books->exec("INSERT INTO admbloqueoanio VALUES ('2025', 'S'), ('2026', 'N'), ('2027', 'N')");

        $this->get(route('office.payroll_sheets.create'))->assertOk()->assertInertia(fn ($page) => $page
            ->where('fiscalYears', fn ($years): bool => collect($years)->pluck('value')->sort()->values()->all() === [2026, 2027])
            ->where('openYearsError', null));

        $this->financiero->books->exec('CREATE TABLE humnomina (id_nom INT PRIMARY KEY, estado VARCHAR(1), tipo TINYINT, mes INT, vigencia INT)');
        $this->financiero->books->exec('CREATE TABLE humnomina_aprobado (id_aprob INT, id_nom INT, estado VARCHAR(1), tipo_mov VARCHAR(3))');
        $this->financiero->books->exec("INSERT INTO humnomina VALUES (1, 'P', 1, 11, 2026), (2, 'S', 1, 12, 2026)");
        $sheet = fn (int $month): PayrollSheet => PayrollSheet::create(['filename' => 'p.xlsx', 'path' => 'p.xlsx', 'fiscal_year' => 2026, 'month' => $month, 'operator' => 'SOI', 'office_user_id' => $this->user->id]);

        $approved = $sheet(11);
        $this->delete(route('office.payroll_sheets.destroy', $approved))->assertSessionHas('office.error');
        $this->assertNotSoftDeleted($approved);
        $open = $sheet(12);
        $this->delete(route('office.payroll_sheets.destroy', $open))->assertSessionHas('office.success');
        $this->assertSoftDeleted($open);
    }

    /**
     * What each account of a printed simulation ends with.
     *
     * @return array<string, int>
     */
    private function balancesOf(string $output): array
    {
        preg_match_all('/^\| (\d+) +\| (\d+) +\| (\d+) +\|$/m', $output, $lines, PREG_SET_ORDER);
        $balances = [];

        foreach ($lines as [, $account, $debit, $credit]) {
            $balances[$account] = ($balances[$account] ?? 0) + (int) $debit - (int) $credit;
        }

        ksort($balances);

        return array_filter($balances);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function command(string $name, array $arguments = [], ?int $exitCode = null): string
    {
        $code = Artisan::call($name, $arguments);
        $output = Artisan::output();
        $exitCode === null || $this->assertSame($exitCode, $code, $output);
        tenancy()->initialize($this->tenant);

        return $output;
    }
}

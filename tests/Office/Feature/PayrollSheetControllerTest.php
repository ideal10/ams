<?php

namespace Tests\Office\Feature;

use App\Office\Models\HumanResources\PayrollSheet;
use App\Office\Models\OfficeUser;
use Database\Factories\Office\Models\OfficeUserFactory;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TenantTestCase;

class PayrollSheetControllerTest extends TenantTestCase
{
    private OfficeUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = OfficeUserFactory::new()->create();

        Http::fake(['*' => Http::response(['ok' => true])]);
    }

    public function test_index_renders_with_payroll_sheets(): void
    {
        PayrollSheet::create([
            'filename' => 'planilla.xlsx',
            'path' => 'payroll-sheets/planilla.xlsx',
            'fiscal_year' => 2024,
            'month' => 1,
            'operator' => 'SOI',
            'office_user_id' => $this->user->id,
        ]);

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.payroll_sheets.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('human-resources/payroll-sheets/Index')
            ->has('payrollSheets', 1)
        );
    }

    public function test_create_renders(): void
    {
        $legacyDatabasePath = tempnam(sys_get_temp_dir(), 'legacy').'.sqlite';
        touch($legacyDatabasePath);
        config(['database.connections.financiero' => ['driver' => 'sqlite', 'database' => $legacyDatabasePath]]);

        $legacyConnectionName = 'tenant'.$this->tenant->id.'legacy';
        DB::connectUsing($legacyConnectionName, ['driver' => 'sqlite', 'database' => $legacyDatabasePath], true);
        DB::connection($legacyConnectionName)->getSchemaBuilder()->create('admbloqueoanio', function ($table) {
            $table->integer('anio');
            $table->string('bloqueado');
        });
        DB::connection($legacyConnectionName)->table('admbloqueoanio')->insert(['anio' => 2024, 'bloqueado' => 'N']);
        DB::disconnect($legacyConnectionName);

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.payroll_sheets.create'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('human-resources/payroll-sheets/Create')
            ->has('fiscalYears', 1)
        );
    }

    public function test_store_rejects_invalid_data(): void
    {
        $response = $this->actingAs($this->user, 'office')
            ->post(route('office.payroll_sheets.store'), []);

        $response->assertSessionHasErrors(['fiscal_year', 'month', 'file']);
    }

    public function test_store_deletes_the_sheet_and_returns_an_error_when_parsing_fails(): void
    {
        Storage::fake('local');

        $file = UploadedFile::fake()->create('planilla.xlsx', 10);

        $response = $this->actingAs($this->user, 'office')
            ->post(route('office.payroll_sheets.store'), [
                'fiscal_year' => (string) now()->subYear()->year,
                'month' => 1,
                'file' => $file,
            ]);

        $response->assertSessionHasErrors(['parse']);
        $this->assertDatabaseCount('payroll_sheets', 0);
    }

    public function test_show_renders(): void
    {
        $payrollSheet = PayrollSheet::create([
            'filename' => 'planilla.xlsx',
            'path' => 'payroll-sheets/planilla.xlsx',
            'fiscal_year' => 2024,
            'month' => 1,
            'operator' => 'SOI',
            'office_user_id' => $this->user->id,
        ]);

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.payroll_sheets.show', $payrollSheet));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('human-resources/payroll-sheets/Show')
        );
    }

    public function test_destroy_voids_an_unapproved_sheet(): void
    {
        Storage::fake('local');

        $payrollSheet = PayrollSheet::create([
            'filename' => 'planilla.xlsx',
            'path' => 'payroll-sheets/planilla.xlsx',
            'fiscal_year' => 2024,
            'month' => 1,
            'operator' => 'SOI',
            'office_user_id' => $this->user->id,
        ]);

        $response = $this->actingAs($this->user, 'office')
            ->delete(route('office.payroll_sheets.destroy', $payrollSheet));

        $response->assertRedirect(route('office.payroll_sheets.index'));
        $this->assertSoftDeleted($payrollSheet);
    }

    public function test_destroy_refuses_to_void_an_approved_sheet(): void
    {
        $payrollSheet = PayrollSheet::create([
            'filename' => 'planilla.xlsx',
            'path' => 'payroll-sheets/planilla.xlsx',
            'fiscal_year' => 2024,
            'month' => 1,
            'operator' => 'SOI',
            'office_user_id' => $this->user->id,
        ]);
        $payrollSheet->forceFill(['approved' => true])->save();

        $response = $this->actingAs($this->user, 'office')
            ->delete(route('office.payroll_sheets.destroy', $payrollSheet));

        $response->assertSessionHas('office.error', 'No se puede anular la planilla: la nómina de ese mes ya está aprobada.');
        $this->assertNotSoftDeleted($payrollSheet);
    }

    public function test_create_asks_financiero_for_the_open_years_once_it_can_say(): void
    {
        $this->financieroSpeaks(capabilities: ['open_years']);
        $this->answers('/open-years', ['ok' => true, 'outcome' => 'listed', 'years' => [2026, 2025]]);

        $this->actingAs($this->user, 'office')->get(route('office.payroll_sheets.create'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('fiscalYears', [['value' => 2026, 'name' => 2026], ['value' => 2025, 'name' => 2025]])
                ->where('openYearsError', null));
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('noAnswers')]
    public function test_create_opens_without_years_when_financiero_does_not_say(array $body, int $status): void
    {
        $this->financieroSpeaks(capabilities: ['open_years']);
        $this->answers('/open-years', $body, $status);

        $this->actingAs($this->user, 'office')->get(route('office.payroll_sheets.create'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('fiscalYears', [])
                ->where('openYearsError', 'No se pudieron consultar las vigencias abiertas en Financiero.'));
    }

    /** Financiero made the payroll, so it says whether the sheet was used; when it does not, nobody knows. */
    public function test_destroy_asks_financiero_whether_the_month_is_approved(): void
    {
        $this->financieroSpeaks(capabilities: ['payroll_approvals']);
        $sheet = PayrollSheet::create(['filename' => 'p.xlsx', 'path' => 'p.xlsx', 'fiscal_year' => 2026, 'month' => 12, 'operator' => 'SOI', 'office_user_id' => $this->user->id]);
        $destroy = fn () => $this->actingAs($this->user, 'office')->delete(route('office.payroll_sheets.destroy', $sheet));

        $this->answers('/payroll-approvals', ['ok' => true, 'outcome' => 'listed', 'approved' => true, 'payrolls' => []]);
        $destroy()->assertSessionHas('office.error', 'No se puede anular la planilla: la nómina de ese mes ya está aprobada.');
        $this->answers('/payroll-approvals', ['ok' => false], 503);
        $destroy()->assertSessionHas('office.error', 'Financiero no responde. No se puede confirmar si la nómina de ese mes ya está aprobada; intente de nuevo.');
        $this->assertNotSoftDeleted($sheet);

        $this->answers('/payroll-approvals', ['ok' => true, 'outcome' => 'listed', 'approved' => false, 'payrolls' => []]);
        $destroy()->assertSessionHas('office.success');
        $this->assertSoftDeleted($sheet);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/payroll-approvals') && $request->data() == ['fiscal_year' => 2026, 'month' => 12]);
    }

    /**
     * @return array<string, array{array<string, mixed>, int}>
     */
    public static function noAnswers(): array
    {
        return ['an error' => [['ok' => false], 500], 'something else' => [['ok' => true], 200]];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function answers(string $path, array $body, int $status = 200): void
    {
        Http::swap(new Factory);
        Http::fake(["*{$path}*" => Http::response($body, $status), '*' => Http::response(['ok' => true])]);
    }
}

<?php

namespace Tests\Private\Feature;

use App\Private\Models\HumanResources\PayrollSheet;
use App\Private\Models\PrivateUser;
use Database\Factories\Private\Models\PrivateUserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TenantTestCase;

class PayrollSheetControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    private PrivateUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = PrivateUserFactory::new()->create();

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
            'private_user_id' => $this->user->id,
        ]);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.payroll_sheets.index'));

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

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.payroll_sheets.create'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('human-resources/payroll-sheets/Create')
            ->has('fiscalYears', 1)
        );
    }

    public function test_store_rejects_invalid_data(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.payroll_sheets.store'), []);

        $response->assertSessionHasErrors(['fiscal_year', 'month', 'file']);
    }

    public function test_store_deletes_the_sheet_and_returns_an_error_when_parsing_fails(): void
    {
        Storage::fake('local');

        $file = UploadedFile::fake()->create('planilla.xlsx', 10);

        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.payroll_sheets.store'), [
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
            'private_user_id' => $this->user->id,
        ]);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.payroll_sheets.show', $payrollSheet));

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
            'private_user_id' => $this->user->id,
        ]);

        $response = $this->actingAs($this->user, 'private')
            ->delete(route('private.payroll_sheets.destroy', $payrollSheet));

        $response->assertRedirect(route('private.payroll_sheets.index'));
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
            'private_user_id' => $this->user->id,
        ]);
        $payrollSheet->forceFill(['approved' => true])->save();

        $response = $this->actingAs($this->user, 'private')
            ->delete(route('private.payroll_sheets.destroy', $payrollSheet));

        $response->assertSessionHasErrors(['delete']);
        $this->assertNotSoftDeleted($payrollSheet);
    }
}

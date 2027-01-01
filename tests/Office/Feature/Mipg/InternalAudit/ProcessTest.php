<?php

namespace Tests\Office\Feature\Mipg\InternalAudit;

use App\Console\Commands\MigrateDfuQuality;
use App\Office\Enums\Authorization\RoleName;
use App\Office\Models\Mipg\Processes\QualityProcess;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Office\Feature\Mipg\InternalAudit\Concerns\BuildsInternalAudit;
use Tests\TenantTestCase;

class ProcessTest extends TenantTestCase
{
    use BuildsInternalAudit;

    private const array NEW_PROCESS = ['name' => 'Talento  humano', 'classification' => '3', 'prefix' => 'tah', 'is_active' => true, 'dependency_code' => 2, 'owner_identification' => '200'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->startOfInternalAudit();
        $this->actingAsRole(RoleName::InternalAuditHead, '100');
    }

    public function test_the_processes_are_brought_with_their_numbers_and_handed_over(): void
    {
        $this->bringFromFinanciero(['--user' => '100'])->expectsOutputToContain('found: 4')->assertExitCode(MigrateDfuQuality::EXIT_WARNINGS)->run();

        $this->assertSame([1, 2, 5, 7], QualityProcess::query()->orderBy('number')->pluck('number')->all());
        $this->assertSame([['18', 'No longer exists in Financiero and has 3 quality documents']], DB::table('dfu_migration_log')->get()->map(fn (object $row): array => [$row->v0_1_id, $row->message])->all());
        // Financiero gets the ids, and who did it.
        $this->assertSame(QualityProcess::query()->orderBy('number')->pluck('id')->all(), array_column($this->financieroProcesses, 'ams_id'));
        Http::assertSent(fn (Request $request): bool => ($request->data()['user_document'] ?? null) === '100');
    }

    public function test_bringing_them_again_duplicates_nothing_and_mends_what_is_different(): void
    {
        $this->bringFromFinanciero()->assertExitCode(MigrateDfuQuality::EXIT_WARNINGS);
        $ids = QualityProcess::query()->orderBy('number')->pluck('id')->all();
        QualityProcess::query()->where('number', 1)->update(['name' => 'Otro', 'owner_identification' => '200']);
        QualityProcess::query()->where('number', 2)->delete();

        $this->bringFromFinanciero()->assertExitCode(MigrateDfuQuality::EXIT_WARNINGS);

        $this->assertSame($ids, QualityProcess::query()->orderBy('number')->pluck('id')->all());
        $this->assertSame(['GESTIÓN FINANCIERA', '200'], array_values(QualityProcess::query()->where('number', 1)->first()->only(['name', 'owner_identification'])));
    }

    public function test_nothing_is_brought_when_financiero_does_not_take_the_handover(): void
    {
        Http::swap(new Factory);
        Http::fake([
            '*/quality-processes' => Http::response(['processes' => $this->financieroProcesses, 'orphan_documents' => []]),
            '*/quality-processes-save' => fn () => $this->financieroRefuses('data.conflict', 'Los procesos cambiaron en Ideal 10 mientras se traían.', 409),
        ]);

        $this->bringFromFinanciero()->expectsOutputToContain('Los procesos cambiaron en Ideal 10 mientras se traían.')->assertFailed()->run();
        $this->assertSame(0, QualityProcess::count());
    }

    public function test_a_process_is_saved_in_financiero_first_which_gives_its_number(): void
    {
        $this->postJson(route('office.mipg.processes.store'), self::NEW_PROCESS)->assertOk()->assertJsonPath('id', 19);

        $process = QualityProcess::query()->sole();
        $this->assertSame(['Talento humano', 'TAH', 'HACIENDA', 'LUIS DIAZ'], array_values($process->only(['name', 'prefix', 'dependency_name', 'owner_name'])));
        $this->assertSame('Talento humano', $this->lastAudit()['attributes']['name']);
        // Who answers for it stays here.
        Http::assertSent(fn (Request $request): bool => array_keys($request->data()['process'] ?? []) === ['ams_id', 'name', 'classification', 'prefix', 'is_active']);
    }

    public function test_nothing_is_saved_without_financiero_but_who_answers_for_it(): void
    {
        $this->bringFromFinanciero()->assertExitCode(MigrateDfuQuality::EXIT_WARNINGS);
        $process = QualityProcess::query()->where('number', 1)->sole();
        $same = ['name' => $process->name, 'classification' => '3', 'prefix' => 'GFI', 'is_active' => true, 'dependency_code' => null, 'owner_identification' => ''];
        $this->putJson(route('office.mipg.processes.update', $process), [...$same, 'owner_identification' => '200'])->assertOk();

        $this->financieroGoesDown();

        $this->postJson(route('office.mipg.processes.store'), [...self::NEW_PROCESS, 'dependency_code' => null, 'owner_identification' => ''])->assertUnprocessable()->assertJsonPath('error', fn (string $error): bool => str_contains($error, 'no se guardó nada'));
        $this->putJson(route('office.mipg.processes.update', $process), [...$same, 'name' => 'Nuevo'])->assertUnprocessable();
        $this->assertSame([4, 'GESTIÓN FINANCIERA'], [QualityProcess::count(), $process->refresh()->name]);

        $this->putJson(route('office.mipg.processes.update', $process), $same)->assertOk();
        $this->assertSame('', $process->refresh()->owner_name);
        $this->get(route('office.mipg.processes.index'))->assertOk();
    }

    public function test_the_prefix_is_not_repeated_and_a_longer_one_only_stays(): void
    {
        $this->financieroProcesses[1]['prefix'] = 'CONTR';
        $this->bringFromFinanciero()->assertExitCode(MigrateDfuQuality::EXIT_WARNINGS);
        $long = QualityProcess::query()->where('number', 2)->sole();

        $this->postJson(route('office.mipg.processes.store'), [...self::NEW_PROCESS, 'prefix' => 'GFI'])->assertJsonValidationErrorFor('prefix');
        $this->postJson(route('office.mipg.processes.store'), [...self::NEW_PROCESS, 'prefix' => 'T-H'])->assertJsonValidationErrorFor('prefix');
        $this->postJson(route('office.mipg.processes.store'), [...self::NEW_PROCESS, 'prefix' => 'TALE'])->assertJsonValidationErrorFor('prefix');
        $this->putJson(route('office.mipg.processes.update', $long), [...self::NEW_PROCESS, 'prefix' => 'CONTR'])->assertOk();
    }

    public function test_a_financiero_that_does_not_take_them_is_only_read(): void
    {
        $this->financieroSpeaks(contract: 0);

        $this->bringFromFinanciero(['--dry-run' => true])->expectsOutputToContain('found: 4')->assertExitCode(MigrateDfuQuality::EXIT_WARNINGS)->run();
        $this->bringFromFinanciero()->expectsOutputToContain('todavía no recibe los procesos')->assertFailed()->run();
        $this->postJson(route('office.mipg.processes.store'), self::NEW_PROCESS)->assertUnprocessable()->assertJsonPath('error', fn (string $error): bool => str_contains($error, 'todavía no recibe los procesos'));

        $this->assertSame(0, QualityProcess::count());
        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST');
    }

    public function test_the_person_in_charge_must_work_in_the_entity(): void
    {
        $this->postJson(route('office.mipg.processes.store'), [...self::NEW_PROCESS, 'owner_identification' => '999'])->assertUnprocessable()->assertJsonPath('error', 'El responsable no tiene un cargo activo en Ideal 10.');
        $this->postJson(route('office.mipg.processes.store'), [...self::NEW_PROCESS, 'dependency_code' => 99])->assertUnprocessable();
        $this->assertSame(0, QualityProcess::count());
    }

    public function test_an_auditor_reads_them_and_changes_nothing(): void
    {
        $this->actingAsRole(RoleName::InternalAuditor);

        $this->get(route('office.mipg.processes.index'))->assertOk();
        $this->postJson(route('office.mipg.processes.store'), self::NEW_PROCESS)->assertForbidden();
    }
}

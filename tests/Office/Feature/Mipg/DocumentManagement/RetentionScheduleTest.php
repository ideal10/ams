<?php

namespace Tests\Office\Feature\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\RetentionScheduleStatus;
use App\Office\Models\Mipg\DocumentManagement\RetentionDocumentType;
use App\Office\Models\Mipg\DocumentManagement\RetentionSchedule;
use App\Office\Services\Mipg\DocumentManagement\RetentionScheduleTemplate;
use App\Office\Services\Mipg\DocumentManagement\RetentionScheduleWriter;
use App\Office\Services\Mipg\DocumentManagement\RetentionSeriesRow;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Spatie\Activitylog\Models\Activity;
use Tests\Office\Feature\Mipg\DocumentManagement\Concerns\BuildsArchive;
use Tests\Office\Feature\Mipg\DocumentManagement\Concerns\FakesOrganization;
use Tests\TenantTestCase;

class RetentionScheduleTest extends TenantTestCase
{
    use BuildsArchive, FakesOrganization;

    private RetentionScheduleWriter $writer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startOfArchive();
        $this->actingAs($this->clerk(), 'office');
        $this->writer = app(RetentionScheduleWriter::class);
    }

    public function test_a_new_version_is_a_draft_with_its_series_and_audit(): void
    {
        $id = $this->postJson(route('office.mipg.document_management.retention_schedules.store'), $this->payload())->assertOk()
            ->assertJsonPath('message', 'Guardada la versión 1.')->json('id');

        $schedule = RetentionSchedule::query()->where('number', $id)->firstOrFail();
        $this->assertSame([RetentionScheduleStatus::Draft, null, 1], [$schedule->status, $schedule->effective_from, $schedule->revision]);
        $this->assertSame(['HACIENDA', '110-05.01', ['Estudios previos', 'Contrato']], [$schedule->series[0]->dependency_name, $schedule->series[0]->fullCode(), $schedule->series[0]->documentTypes->pluck('name')->all()]);
        $this->assertSame(['110-05.01 · CONTRATOS / Contratos de obra · hybrid, 2 + 3 años, S · Estudios previos; Contrato · Muestra del 10%'], $this->lastAudit()['attributes']['series']);

        $this->get(route('office.mipg.document_management.retention_schedules.show', $id))->assertOk()
            ->assertInertia(fn ($page) => $page->component('mipg/document-management/retention-schedules/Form')
                ->where('schedule.approval_date', '2026-01-10')->where('series.0.dependency_name', 'HACIENDA')->where('options.is_available', true)->has('options.dependencies', 2));
    }

    public function test_a_date_that_does_not_exist_and_a_wrong_row_are_refused(): void
    {
        $this->postJson(route('office.mipg.document_management.retention_schedules.store'), $this->payload(['approval_date' => '2026-02-30']))->assertUnprocessable()->assertJsonValidationErrors('approval_date');
        $this->postJson(route('office.mipg.document_management.retention_schedules.store'), $this->payload(rows: [self::seriesRow(['disposition' => 'M'])]))->assertUnprocessable()
            ->assertJsonPath('error', 'Serie 1: la disposición final debe ser CT, S o E.');
        $this->assertSame(0, RetentionSchedule::count());
    }

    public function test_an_unknown_dependency_saves_nothing(): void
    {
        $this->assertRefused('La dependencia 7 de la serie 110-05.01 no existe.', fn () => $this->draftSchedule([self::seriesRow(['dependency_code' => 7])]));
        $this->assertSame(0, RetentionSchedule::count());
    }

    public function test_without_financiero_a_version_opens_but_is_not_saved(): void
    {
        $schedule = $this->draftSchedule();
        $this->financieroGoesDown();

        $this->get(route('office.mipg.document_management.retention_schedules.show', $schedule))->assertOk()
            ->assertInertia(fn ($page) => $page->where('options.is_available', false)->where('series.0.dependency_name', 'HACIENDA'));
        $this->postJson(route('office.mipg.document_management.retention_schedules.store'), $this->payload())->assertUnprocessable()
            ->assertJsonPath('error_key', 'exceptions.office.document_management.organization_unavailable');
    }

    public function test_an_edit_audits_only_what_changed(): void
    {
        $schedule = $this->draftSchedule([self::seriesRow(), self::seriesRow(['series_code' => '06'])]);

        $this->putJson(
            route('office.mipg.document_management.retention_schedules.update', $schedule),
            [...$this->payload(['name' => 'TRD 2027'], [self::seriesRow(['central_years' => 8]), self::seriesRow(['series_code' => '06'])]), 'revision' => 1],
        )->assertOk();

        $audit = $this->lastAudit();
        $this->assertSame('TRD 2027', $audit['attributes']['name']);
        $this->assertSame(['name', 'series'], array_keys($audit['attributes']));
        $this->assertCount(1, $audit['attributes']['series']);
        $this->assertStringContainsString('2 + 3 años', $audit['old']['series'][0]);
        $this->assertSame(2, $schedule->refresh()->revision);
    }

    public function test_a_form_opened_before_another_save_is_refused(): void
    {
        $schedule = $this->draftSchedule();
        $rows = RetentionSeriesRow::list([self::seriesRow()]);
        $this->writer->update($schedule, 1, self::scheduleHeader(), $rows);

        $this->assertRefused('Otra persona guardó cambios', fn () => $this->writer->update($schedule, 1, self::scheduleHeader(), $rows));
    }

    public function test_a_new_version_in_force_closes_the_previous_one_the_day_before(): void
    {
        $first = $this->currentSchedule();
        $second = $this->writer->duplicate($first);
        $this->writer->update($second, 1, self::scheduleHeader(['name' => 'TRD 2']), RetentionSeriesRow::list([self::seriesRow()]));

        $this->assertRefused('después del 01/04/2026', fn () => $this->writer->activate($second, '2026-04-01'));

        $this->postJson(route('office.mipg.document_management.retention_schedules.activate', $second), ['date' => '2026-10-01'])->assertOk();

        $this->assertSame([RetentionScheduleStatus::Historical, '2026-09-30'], [$first->refresh()->status, $first->effective_until->toDateString()]);
        $this->assertSame(
            [null, $first->id, $first->id, $second->id, $second->id],
            array_map(fn (string $day): ?string => RetentionSchedule::query()->inForceOn($day)->value('id'), ['2026-03-31', '2026-04-01', '2026-09-30', '2026-10-01', self::TODAY]),
        );
    }

    public function test_it_cannot_be_in_force_without_its_validation_nor_series_nor_in_the_future(): void
    {
        $pending = $this->draftSchedule(header: ['validation_act' => null]);
        $empty = $this->draftSchedule([]);
        $ready = $this->draftSchedule();

        $this->assertRefused('convalidación', fn () => $this->writer->activate($pending, self::TODAY));
        $this->assertRefused('no tiene series', fn () => $this->writer->activate($empty, self::TODAY));
        $this->assertRefused('fecha futura', fn () => $this->writer->activate($ready, '2026-12-23'));
    }

    public function test_the_day_is_the_one_in_colombia(): void
    {
        $this->travelTo('2026-12-23 03:00:00');

        $this->assertRefused('fecha futura', fn () => $this->writer->activate($this->draftSchedule(), '2026-12-23'));
    }

    public function test_an_approved_version_only_takes_its_registration(): void
    {
        $schedule = $this->currentSchedule();

        $this->assertRefused('ya fue aprobada', fn () => $this->writer->update($schedule, 2, self::scheduleHeader(), []));
        $this->deleteJson(route('office.mipg.document_management.retention_schedules.destroy', $schedule))->assertUnprocessable();
        $this->postJson(route('office.mipg.document_management.retention_schedules.register', $schedule), ['number' => 'TRD-55', 'date' => '2026-06-01'])->assertOk();

        $this->assertSame(['registry_number' => 'TRD-55', 'registry_date' => '2026-06-01'], $this->lastAudit()['attributes']);
    }

    public function test_a_copy_brings_the_series_and_types_but_not_the_acts(): void
    {
        $id = $this->postJson(route('office.mipg.document_management.retention_schedules.duplicate', $this->draftSchedule()))->assertOk()->json('id');
        $copy = RetentionSchedule::query()->where('number', $id)->firstOrFail();

        $this->assertSame(['Copia de TRD 2026', 2, null, RetentionScheduleStatus::Draft], [$copy->name, $copy->number, $copy->approval_act, $copy->status]);
        $this->assertSame(['Estudios previos', 'Contrato'], $copy->series[0]->documentTypes->pluck('name')->all());
    }

    public function test_a_draft_is_deleted_with_what_it_had_in_the_audit(): void
    {
        $schedule = $this->draftSchedule();

        $this->deleteJson(route('office.mipg.document_management.retention_schedules.destroy', $schedule))->assertOk();

        $this->assertModelMissing($schedule);
        $this->assertSame(0, RetentionDocumentType::count());
        [$deleted, $series] = Activity::query()->latest('id')->take(2)->get()->all();
        $this->assertSame(['deleted', 'TRD 2026'], [$deleted->event, $deleted->attribute_changes['old']['name']]);
        $this->assertCount(1, $series->attribute_changes['old']['series']);
    }

    public function test_the_audit_of_a_long_table_says_how_many_series_it_leaves_out(): void
    {
        $this->draftSchedule(array_map(fn (int $number): array => self::seriesRow(['series_code' => (string) $number, 'document_types' => []]), range(1, 120)));

        $lines = $this->lastAudit()['attributes']['series'];
        $this->assertCount(101, $lines);
        $this->assertSame('… y 20 series más', end($lines));
    }

    public function test_the_excel_of_a_version_loads_back_and_a_wrong_one_names_its_rows(): void
    {
        $schedule = $this->draftSchedule();
        $path = tempnam(sys_get_temp_dir(), 'trd');
        file_put_contents($path, $this->get(route('office.mipg.document_management.retention_schedules.excel', $schedule))->assertOk()->streamedContent());

        $this->postJson(route('office.mipg.document_management.retention_schedules.read_template'), ['file' => new UploadedFile($path, 'trd.xlsx', test: true)])->assertOk()
            ->assertJsonPath('series.0.code', '110-05.01')->assertJsonPath('series.0.dependency_name', 'HACIENDA');

        $this->write(RetentionScheduleTemplate::build([], [self::seriesRow(['dependency_code' => 7])]), $path);
        $this->postJson(route('office.mipg.document_management.retention_schedules.read_template'), ['file' => new UploadedFile($path, 'trd.xlsx', test: true)])->assertUnprocessable()
            ->assertJsonPath('lines', ['Fila 4: la dependencia 7 no existe.']);

        $this->postJson(route('office.mipg.document_management.retention_schedules.read_template'), ['file' => UploadedFile::fake()->createWithContent('trd.xlsx', 'no')])->assertUnprocessable()
            ->assertJsonPath('error', 'No se pudo leer el archivo. Use la plantilla en formato .xlsx.');
        unlink($path);
    }

    public function test_the_template_downloads_or_says_why_it_does_not(): void
    {
        $url = route('office.mipg.document_management.retention_schedules.template');

        $this->getJson($url)->assertOk()->assertDownload('plantilla_trd.xlsx');

        $this->financieroGoesDown();
        $this->getJson($url)->assertUnprocessable()->assertJsonPath('error_key', 'exceptions.office.document_management.organization_unavailable');

        auth('office')->logout();
        $this->getJson($url)->assertUnauthorized();
    }

    public function test_the_schedule_and_its_chart_print(): void
    {
        $schedule = $this->draftSchedule();

        foreach (['pdf', 'chart'] as $format) {
            $response = $this->get(route('office.mipg.document_management.retention_schedules.'.$format, $schedule))->assertOk();
            $this->assertStringStartsWith('%PDF', $response->getContent());
            $this->assertStringContainsString('/MediaBox [0.000 0.000 792.000 612.000]', $response->getContent());
        }
    }

    /**
     * @param  array<string, mixed>  $changes
     * @param  list<array<string, mixed>>|null  $rows
     * @return array<string, mixed>
     */
    private function payload(array $changes = [], ?array $rows = null): array
    {
        return [...self::scheduleHeader($changes), 'series' => json_encode($rows ?? [self::seriesRow()])];
    }

    private function write(Spreadsheet $spreadsheet, string $path): void
    {
        IOFactory::createWriter($spreadsheet, 'Xlsx')->save($path);
    }
}

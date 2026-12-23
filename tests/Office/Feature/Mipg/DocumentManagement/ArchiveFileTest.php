<?php

namespace Tests\Office\Feature\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\ArchiveStage;
use App\Office\Enums\Mipg\DocumentManagement\LocationKind;
use App\Office\Models\Mipg\DocumentManagement\ArchiveFile;
use App\Office\Models\Mipg\DocumentManagement\RetentionSchedule;
use App\Office\Models\OfficeUser;
use App\Office\Services\Mipg\DocumentManagement\ArchiveFileSearch;
use App\Office\Services\Mipg\DocumentManagement\ArchiveLocationTree;
use App\Office\Services\Mipg\DocumentManagement\ArchiveLocationWriter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Office\Feature\Mipg\DocumentManagement\Concerns\BuildsArchive;
use Tests\Office\Feature\Mipg\DocumentManagement\Concerns\FakesOrganization;
use Tests\TenantTestCase;

/**
 * LUIS (200) works in the dependency of the series; ANA (100), in another;
 * the document 999 works nowhere.
 */
class ArchiveFileTest extends TenantTestCase
{
    use BuildsArchive, FakesOrganization;

    private const string ROUTE = 'office.mipg.document_management.archive_files.';

    private OfficeUser $luis;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->startOfArchive();
        $this->luis = $this->clerk();
        $this->actingAs($this->luis, 'office');
        $this->currentSchedule(from: '2026-01-01');
    }

    public function test_a_file_takes_its_number_series_and_third_party_and_is_audited(): void
    {
        $this->postJson(route(self::ROUTE.'store'), $this->fileForm())->assertOk()->assertJsonPath('id', '2026-00001');
        $this->postJson(route(self::ROUTE.'store'), $this->fileForm(['party_identification' => '900']))->assertOk()->assertJsonPath('id', '2026-00002');

        $file = $this->catalogOf($this->luis)->row($this->catalogOf($this->luis)->find('2026-00002'));
        $this->assertSame(
            ['110-05.01', 'CONTRATOS / Contratos de obra', 'HACIENDA', 'open', 'MARIA LOPEZ', 0],
            [$file['series_code'], $file['series_name'], $file['dependency_name'], $file['status'], $file['party_name'], $file['folios']],
        );
        $this->assertSame('Contrato 15 de 2026', $this->lastAudit()['attributes']['subject']);
        $this->assertArrayNotHasKey('retention_series_id', $this->lastAudit()['attributes']);
    }

    public function test_the_form_refuses_what_is_incomplete(): void
    {
        foreach ([
            ['subject' => ''], ['series_id' => ''], ['access_level' => 'classified'], ['opened_on' => '2026-12-23'], ['support' => 'stone'],
        ] as $changes) {
            $this->postJson(route(self::ROUTE.'store'), $this->fileForm($changes))->assertUnprocessable()->assertJsonValidationErrors($changes === ['access_level' => 'classified'] ? 'access_reason' : array_key_first($changes));
        }
        $this->postJson(route(self::ROUTE.'store'), $this->fileForm(['party_identification' => '901']))->assertUnprocessable()->assertJsonPath('error', 'El tercero no existe o no está activo en Financiero.');

        // What does not apply is not kept.
        $this->postJson(route(self::ROUTE.'store'), $this->fileForm(['access_reason' => 'x', 'support' => 'electronic', 'folder' => '3', 'opened_on' => null]))->assertOk();
        $file = ArchiveFile::sole();
        $this->assertSame(['', '', self::TODAY], [$file->access_reason, $file->folder, $file->opened_on->toDateString()]);
    }

    public function test_an_employee_only_opens_files_of_their_dependency(): void
    {
        $this->assertRefused('La serie no está en la tabla', fn () => $this->writerOf($this->clerk('100'))->create($this->fileForm()));
        $this->assertSame('2026-00001', $this->writerOf($this->keeper())->create($this->fileForm())->number);
    }

    public function test_another_dependency_neither_sees_nor_downloads_a_file(): void
    {
        $file = $this->fileWith([self::electronic()]);
        $url = route(self::ROUTE.'document', [$file, $file->documents()->sole()]);

        foreach (['100', '999', null] as $document) {
            $this->actingAs($stranger = $this->clerk($document), 'office');
            $this->get(route(self::ROUTE.'show', $file))->assertNotFound();
            $this->get($url)->assertNotFound();
            $this->get(route(self::ROUTE.'index'))->assertOk()->assertInertia(fn ($page) => $page->where('files.total', 0)->whereNot('accessNotice', $document === '100' ? 'x' : ''));
            $this->postJson(route(self::ROUTE.'reopen', $file), ['reason' => 'x'])->assertNotFound();
            $this->assertRefused('no puede cambiarlo', fn () => $this->writerOf($stranger)->addDocuments($file, [self::paper()]));
        }

        foreach ([$this->luis, $this->keeper()] as $reader) {
            $this->actingAs($reader, 'office')->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertStreamedContent('contenido');
        }
        $this->get($url.'?download=1')->assertHeader('Content-Type', 'application/octet-stream')->assertDownload('Contrato.txt');
    }

    public function test_a_document_is_only_delivered_through_its_own_file(): void
    {
        $file = $this->fileWith([self::electronic()]);
        $other = $this->fileWith([self::electronic()]);

        $this->get(route(self::ROUTE.'document', [$other, $file->documents()->sole()]))->assertNotFound();
        $this->postJson(route(self::ROUTE.'withdraw', [$other, $file->documents()->sole()]), ['reason' => 'x'])->assertNotFound();
    }

    public function test_a_reserved_file_is_read_only_with_access(): void
    {
        $writer = $this->writerOf($this->luis);
        $file = $this->fileWith([self::electronic()], ['access_level' => 'reserved', 'access_reason' => 'Ley 1712 de 2014, art. 19']);
        $url = route(self::ROUTE.'document', [$file, $file->documents()->sole()]);

        // A colleague of the same dependency does not know it exists; who keeps the archive cannot open its documents.
        $this->actingAs($this->clerk('300'), 'office')->get(route(self::ROUTE.'show', $file))->assertNotFound();
        $this->actingAs($this->keeper(), 'office')->get(route(self::ROUTE.'show', $file))->assertOk()
            ->assertInertia(fn ($page) => $page->where('file.can_manage', true)->where('file.can_read', false));
        $this->get($url)->assertNotFound();

        $writer->grant($file, '100');
        $this->assertSame('100 ANA PEREZ', $this->lastAudit()['attributes']['access']);
        $ana = $this->clerk('100');
        $this->actingAs($ana, 'office')->get($url)->assertOk();
        $this->get(route(self::ROUTE.'show', $file))->assertInertia(fn ($page) => $page->where('file.can_manage', false)->where('options', null));
        $this->assertRefused('ya tiene acceso', fn () => $writer->grant($file, '100'));

        $writer->revoke($file, '100');
        $this->get($url)->assertNotFound();
        $this->assertRefused('no existe', fn () => $writer->grant($file, '999'));
        $this->assertRefused('no tenía acceso', fn () => $writer->revoke($file, '100'));
    }

    public function test_without_financiero_nobody_is_of_a_dependency(): void
    {
        $file = $this->fileWith([self::electronic()]);
        $eva = $this->clerk('300');
        $this->assertSame(1, $this->catalogOf($eva)->search(new ArchiveFileSearch, 1)['total']);

        $this->financieroGoesDown();

        $this->assertSame(0, $this->catalogOf($eva)->search(new ArchiveFileSearch, 1)['total']);
        $this->actingAs($eva, 'office')->get(route(self::ROUTE.'show', $file))->assertNotFound();
        $this->get(route(self::ROUTE.'create'))->assertOk()->assertInertia(fn ($page) => $page->where('options.series', [])->where('accessNotice', fn (string $notice): bool => str_contains($notice, 'Financiero no responde')));
        $this->postJson(route(self::ROUTE.'store'), $this->fileForm())->assertUnprocessable();
        $this->getJson(route(self::ROUTE.'parties', ['search' => 'maria']))->assertUnprocessable();
        $this->getJson(route(self::ROUTE.'employees'))->assertUnprocessable();

        // Who opened it still works on it, and who keeps the archive sees everything.
        $this->actingAs($this->luis, 'office')->get(route(self::ROUTE.'show', $file))->assertOk()->assertInertia(fn ($page) => $page->where('file.can_manage', true));
        $this->assertSame(1, $this->catalogOf($this->keeper())->search(new ArchiveFileSearch, 1)['total']);
    }

    public function test_paper_is_numbered_by_folios_and_with_electronic_documents_the_file_is_hybrid(): void
    {
        $file = $this->writerOf($this->luis)->create($this->fileForm());

        $this->post(route(self::ROUTE.'add_documents', $file), ['documents' => [
            ['type' => 'Estudios previos', 'name' => 'Estudios', 'date' => '2026-02-10', 'is_paper' => '1', 'folios' => '3'],
            ['type' => 'Contrato', 'name' => 'Contrato', 'date' => '2026-03-01', 'is_paper' => '0', 'upload' => UploadedFile::fake()->createWithContent('../Contrato 15.TXT', 'contenido')],
            ['type' => 'Acta', 'name' => 'Acta', 'date' => '2026-04-01', 'is_paper' => '1', 'folios' => '1'],
        ]], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('message', '3 documentos agregados.');

        $detail = $this->detail($file);
        $this->assertSame(['hybrid', 4, 3, 1, '2026-02-10', '2026-04-01'], [$detail['support'], $detail['folios'], $detail['documents_count'], $detail['electronic_count'], $detail['first_date'], $detail['last_date']]);
        $this->assertSame(['1-3', '', '4'], array_column($detail['documents'], 'folio_range'));
        $this->assertSame([hash('sha256', 'contenido'), 'Contrato 15.TXT'], [$detail['documents'][1]['sha256'], $detail['documents'][1]['original_name']]);
        $this->assertSame('hybrid', $this->lastAudit()['attributes']['support']);
        $this->assertCount(3, $this->lastAudit()['attributes']['documents']);
        $this->assertSame('2. Contrato: Contrato, 2026-03-01, Contrato 15.TXT', $this->lastAudit()['attributes']['documents'][1]);
    }

    public function test_documents_enter_all_or_none(): void
    {
        $file = $this->writerOf($this->luis)->create($this->fileForm());
        $row = ['type' => 'Contrato', 'name' => 'Contrato', 'date' => '2026-03-01', 'is_paper' => '0'];
        $send = fn (array ...$rows) => $this->post(route(self::ROUTE.'add_documents', $file), ['documents' => $rows], ['Accept' => 'application/json']);

        $send($row)->assertUnprocessable()->assertJsonPath('errors', ['documents.0.upload' => ['Documento 1: no se recibió el archivo. Puede pesar más de lo permitido, o son demasiados a la vez.']]);
        $send([...$row, 'is_paper' => '1', 'folios' => '0'])->assertUnprocessable()->assertJsonValidationErrors('documents.0.folios');
        $send()->assertUnprocessable();
        $good = [...$row, 'upload' => UploadedFile::fake()->createWithContent('a.txt', 'a')];
        $send($good, [...$row, 'upload' => UploadedFile::fake()->createWithContent('a.php', 'a')])->assertUnprocessable()->assertJsonPath('error_key', 'exceptions.office.document_management.document.format');

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(0, $file->documents()->count());
    }

    public function test_a_withdrawn_document_stays_listed_with_its_reason(): void
    {
        $file = $this->fileWith([self::paper(), self::paper('Acta', '2026-04-01', 2)]);
        $first = $file->documents()->first();

        $this->postJson(route(self::ROUTE.'withdraw', [$file, $first]), [])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson(route(self::ROUTE.'withdraw', [$file, $first]), ['reason' => 'Es de otro contrato'])->assertOk();

        $detail = $this->detail($file);
        $this->assertSame([2, 1], [$detail['folios'], $detail['documents_count']]);
        $this->assertSame(['', '1-2'], array_column($detail['documents'], 'folio_range'));
        $this->assertSame('Retirado: Es de otro contrato', $this->lastAudit()['attributes']['withdrawn_document']);
        $this->assertRefused('ya fue retirado', fn () => $this->writerOf($this->luis)->withdraw($file, $first, 'x'));
    }

    public function test_the_retention_counts_from_the_closing_with_the_table_of_that_day(): void
    {
        $file = $this->fileWith([self::paper()]);
        $own = $file->retention_series_id;
        $second = $this->currentSchedule([self::seriesRow(['management_years' => 4, 'disposition' => 'E'])], '2026-06-01');
        $new = $second->series()->sole()->id;

        $this->getJson(route(self::ROUTE.'closing_options', [$file, 'date' => '2026-05-31']))->assertOk()->assertJsonPath('suggested', $own)->assertJsonPath('is_own_schedule', true);
        $this->getJson(route(self::ROUTE.'closing_options', [$file, 'date' => '2026-06-30']))->assertJsonPath('suggested', $new)->assertJsonPath('is_own_schedule', false)->assertJsonCount(1, 'series');
        $this->postJson(route(self::ROUTE.'close', $file), ['series_id' => $own, 'date' => '2026-06-30'])->assertUnprocessable()->assertJsonPath('error', 'La serie no está en la tabla de retención vigente para su dependencia.');

        $this->postJson(route(self::ROUTE.'close', $file), ['series_id' => $new, 'date' => '2026-06-30'])->assertOk();

        $detail = $this->detail($file);
        $this->assertSame(
            ['closed', '2026-06-30', 4, 3, 'E', '2030-06-30', '2033-06-30'],
            [$detail['status'], $detail['closed_on'], $detail['management_years'], $detail['central_years'], $detail['disposition'], $detail['management_until'], $detail['central_until']],
        );
        $this->assertSame(64, strlen($detail['index_hash']));
        $this->assertSame(['closed', '2030-06-30'], [$this->lastAudit()['attributes']['status'], substr((string) $this->lastAudit()['attributes']['management_until'], 0, 10)]);
    }

    public function test_paper_closed_before_the_first_table_takes_the_one_it_was_opened_with(): void
    {
        $file = $this->fileWith([self::paper(date: '2025-02-10')], ['opened_on' => '2025-01-01']);

        $this->writerOf($this->luis)->close($file, $file->retention_series_id, '2025-03-01');

        $this->assertSame('2027-03-01', $file->refresh()->management_until->toDateString());
    }

    public function test_a_closed_file_takes_nothing_until_it_is_reopened(): void
    {
        $writer = $this->writerOf($this->luis);
        $file = $writer->create($this->fileForm());
        $series = $file->retention_series_id;
        $this->assertRefused('no tiene documentos', fn () => $writer->close($file, $series, self::TODAY));
        $writer->addDocuments($file, [self::paper()]);
        $this->assertRefused('La fecha de cierre', fn () => $writer->close($file, $series, '2026-02-09'));
        $this->assertRefused('La fecha de cierre', fn () => $writer->close($file, $series, '2026-12-23'));
        $writer->close($file, $series, '2026-03-01');

        $revision = $file->refresh()->revision;
        $this->assertRefused('no está abierto', fn () => $writer->addDocuments($file, [self::electronic()]));
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertRefused('no está abierto', fn () => $writer->withdraw($file, $file->documents()->sole(), 'x'));
        $this->assertRefused('no está abierto', fn () => $writer->update($file, $revision, $this->fileForm()));

        $this->postJson(route(self::ROUTE.'reopen', $file), ['reason' => 'Faltaba el acta'])->assertOk();
        $this->assertSame('Faltaba el acta', $this->lastAudit()['attributes']['reopening_reason']);
        $file->refresh();
        $this->assertSame(['open', null, null, ''], [$file->status->value, $file->closed_on, $file->management_until, $file->index_hash]);
        $writer->addDocuments($file, [self::paper('Acta')]);
    }

    public function test_a_file_out_of_the_office_archive_is_not_reopened(): void
    {
        $file = $this->closedFile($this->luis);
        $file->update(['stage' => ArchiveStage::Central]);
        $writer = $this->writerOf($this->luis);

        $this->assertRefused('siga en el archivo de gestión', fn () => $writer->reopen($file, 'x'));
        $this->assertRefused('no está abierto', fn () => $writer->addDocuments($file, [self::paper()]));
        $this->assertRefused('solo su encargado', fn () => $writer->locate($file, null, ''));
        $this->writerOf($this->keeper())->locate($file, null, '4');
        $this->assertSame('4', $file->refresh()->folder);
    }

    public function test_an_altered_electronic_document_is_not_delivered_and_stops_the_closing(): void
    {
        $file = $this->fileWith([self::electronic()], ['support' => 'electronic']);
        $document = $file->documents()->sole();

        Storage::disk('local')->put($document->path, 'otro contenido');

        $this->get(route(self::ROUTE.'document', [$file, $document]))->assertStatus(409);
        $this->assertRefused('cambió desde que se cargó', fn () => $this->writerOf($this->luis)->close($file, $file->retention_series_id, self::TODAY));
        Storage::disk('local')->delete($document->path);
        $this->get(route(self::ROUTE.'document', [$file, $document]))->assertStatus(409);
    }

    public function test_an_edit_opened_before_another_save_is_refused(): void
    {
        $file = $this->writerOf($this->luis)->create($this->fileForm(['party_identification' => '900']));
        $this->financieroGoesDown();

        // The third party did not change, so Financiero is not needed.
        $this->putJson(route(self::ROUTE.'update', $file), [...$this->fileForm(['party_identification' => '900', 'subject' => 'Contrato 16']), 'revision' => 1])->assertOk();

        $this->assertSame(['attributes' => ['subject' => 'Contrato 16'], 'old' => ['subject' => 'Contrato 15 de 2026']], $this->lastAudit()->toArray());
        $this->putJson(route(self::ROUTE.'update', $file), [...$this->fileForm(), 'revision' => 1])->assertUnprocessable()->assertJsonPath('error_key', 'exceptions.office.document_management.file.changed_by_another');
    }

    public function test_the_paper_goes_to_an_active_place_of_its_archive(): void
    {
        $places = app(ArchiveLocationWriter::class);
        $deposit = $places->create(ArchiveStage::Management, LocationKind::Deposit, null, '1', '');
        $office = $places->create(ArchiveStage::Management, LocationKind::Box, $deposit->number, '7', '');
        $central = $places->create(ArchiveStage::Central, LocationKind::Box, null, '8', '');
        $file = $this->writerOf($this->luis)->create($this->fileForm(['location_id' => $office->id, 'folder' => '2']));
        $this->assertSame('Depósito 1 / Caja 7', $this->lastAudit()['attributes']['location']);

        $row = $this->detail($file);
        $this->assertSame(['Depósito 1 / Caja 7', '7', '2'], [$row['location'], $row['box'], $row['folder']]);
        $this->assertSame([1, 1, 0], array_column(app(ArchiveLocationTree::class)->all(), 'files'));
        $this->get(route('office.mipg.document_management.central_archive.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->has('places', 1)->where('places.0.path', 'Depósito 1 / Caja 7')->where('places.0.files', 1)->where('withoutPlace', 0));
        $this->getJson(route('office.mipg.document_management.central_archive.files', $office))->assertJsonPath('files.0.number', $file->number);
        $this->assertSame([], $this->catalogOf($this->clerk('100'))->keptIn($office->id));

        $this->postJson(route(self::ROUTE.'locate', $file), ['location_id' => $central->id])->assertUnprocessable()->assertJsonPath('error', 'La ubicación no existe, está inactiva o es de otro archivo.');
        $this->postJson(route(self::ROUTE.'locate', $file), [])->assertOk();
        $this->assertSame(['old' => ['folder' => '2', 'location' => 'Depósito 1 / Caja 7'], 'attributes' => ['folder' => '', 'location' => '']], collect($this->lastAudit())->sortKeysDesc()->toArray());
        $this->assertSame(1, $this->catalogOf($this->luis)->withoutPlace());
    }

    public function test_the_search_filters_and_ignores_what_is_not_in_its_lists(): void
    {
        $this->fileWith([], ['subject' => 'Puente 100%', 'party_identification' => '900']);
        $this->closedFile($this->luis);
        $total = fn (array $filters): int => $this->catalogOf($this->luis)->search(ArchiveFileSearch::fromInput($filters), 1)['total'];

        $this->assertSame([1, 1, 1, 0], [$total(['search' => '100%']), $total(['search' => 'maria']), $total(['search' => '2026-00002']), $total(['search' => '%_%'])]);
        $this->assertSame([1, 1, 2, 0], [$total(['status' => 'closed']), $total(['status' => 'open', 'dependency' => '2']), $total(['status' => 'lost', 'from' => '2026-13-01']), $total(['from' => '2026-02-02'])]);
        $this->assertSame(['code' => 2, 'name' => 'HACIENDA'], $this->catalogOf($this->luis)->dependencies()[0]);
    }

    public function test_the_control_sheet_the_index_and_the_labels_print(): void
    {
        $box = app(ArchiveLocationWriter::class)->create(ArchiveStage::Management, LocationKind::Box, null, '7', '');
        $file = $this->fileWith([self::paper(), self::electronic()], ['location_id' => $box->id]);
        $this->writerOf($this->luis)->close($file, $file->retention_series_id, self::TODAY);

        foreach ([route(self::ROUTE.'control_sheet', $file), route(self::ROUTE.'document_index', $file), route(self::ROUTE.'label', $file), route('office.mipg.document_management.central_archive.label', $box)] as $url) {
            $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
        $this->actingAs($this->clerk('100'), 'office')->get(route('office.mipg.document_management.central_archive.label', $box))->assertNotFound();
    }

    public function test_an_entity_that_starts_is_told_what_is_missing(): void
    {
        $notices = fn (string $page): array => $this->get(route('office.mipg.document_management.'.$page))->assertOk()->inertiaProps('notices');
        $this->assertSame(['office_places', 'central_places'], array_column($notices('central_archive.index'), 'key'));

        RetentionSchedule::query()->update(['status' => 'draft']);
        [$schedule, $places] = $notices('archive_files.create');
        $this->assertSame([true, route('office.mipg.document_management.retention_schedules.show', 1)], [$schedule['is_required'], $schedule['url']]);
        $this->assertStringContainsString('«TRD 2026» está en borrador', $schedule['message']);
        $this->assertFalse($places['is_required']);

        app(ArchiveLocationWriter::class)->create(ArchiveStage::Management, LocationKind::Deposit, null, '1', '');
        $this->assertSame(['schedule'], array_column($notices('archive_files.index'), 'key'));
    }

    /**
     * @param  list<array<string, mixed>>  $documents
     * @param  array<string, mixed>  $form
     */
    private function fileWith(array $documents, array $form = []): ArchiveFile
    {
        $file = $this->writerOf($this->luis)->create($this->fileForm($form));

        if ($documents !== []) {
            $this->writerOf($this->luis)->addDocuments($file, $documents);
        }

        return $file->refresh();
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(ArchiveFile $file): array
    {
        return $this->catalogOf($this->luis)->detail($this->catalogOf($this->luis)->find($file->number));
    }
}

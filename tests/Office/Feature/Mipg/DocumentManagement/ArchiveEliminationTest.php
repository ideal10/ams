<?php

namespace Tests\Office\Feature\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\ArchiveEliminationStatus;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveFileStatus;
use App\Office\Enums\Mipg\DocumentManagement\TransferKind;
use App\Office\Models\Mipg\DocumentManagement\ArchiveDocument;
use App\Office\Models\Mipg\DocumentManagement\ArchiveElimination;
use App\Office\Models\Mipg\DocumentManagement\ArchiveFile;
use App\Office\Models\Mipg\DocumentManagement\RetentionSchedule;
use App\Office\Models\OfficeUser;
use Illuminate\Support\Facades\Storage;
use Tests\Office\Feature\Mipg\DocumentManagement\Concerns\BuildsArchive;
use Tests\Office\Feature\Mipg\DocumentManagement\Concerns\FakesOrganization;
use Tests\TenantTestCase;

/**
 * A registered table; the files 1 and 2 in the central archive, closed on
 * 2026-03-10 with one electronic document withdrawn and another in force; the
 * file 3 open. Today is the day their five years end.
 */
class ArchiveEliminationTest extends TenantTestCase
{
    use BuildsArchive, FakesOrganization;

    private const string ROUTE = 'office.mipg.document_management.eliminations.';

    private const string ONE = '2026-00001';

    private const string TWO = '2026-00002';

    private const string DUE = '2031-03-10';

    /** 60 business days after 2031-03-10: twelve weeks and five holidays (March 24, April 10 and 11, May 1 and 26). */
    private const string PUBLISHED_UNTIL = '2031-06-09';

    private OfficeUser $luis;

    private OfficeUser $keeper;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->startOfArchive();
        $this->luis = $this->clerk();
        $this->keeper = $this->keeper();
        $this->currentSchedule(from: '2026-01-01')->update(['registry_number' => 'RUSD-1', 'registry_date' => '2026-04-01']);
        $writer = $this->writerOf($this->luis);

        foreach ([1, 2, 3] as $number) {
            $file = $writer->create($this->fileForm(['subject' => "Contrato {$number}"]));
            $writer->addDocuments($file, [self::paper(), self::electronic("borrador {$number}"), self::electronic("contrato {$number}")]);
            $writer->withdraw($file, $file->documents()->where('name', "borrador {$number}")->sole(), 'Era un borrador');

            if ($number < 3) {
                $writer->close($file, $file->retention_series_id, '2026-03-10');
                $file->refresh()->update(['stage' => 'central']);
            }
        }

        $this->travelTo(self::DUE.' 15:00:00');
        $this->actingAs($this->keeper, 'office');
    }

    public function test_it_is_proposed_published_approved_and_executed(): void
    {
        $paths = ArchiveDocument::query()->where('path', '!=', '')->whereRelation('file', 'status', 'closed')->join('archive_files', 'archive_files.id', '=', 'archive_file_id')
            ->orderBy('archive_files.sequence')->orderBy('position')->pluck('path')->all();
        $this->assertCount(4, $paths);

        $this->postJson(route(self::ROUTE.'store'), ['reason' => 'Retención cumplida', 'files' => [self::ONE, self::TWO]])->assertOk()->assertJsonPath('id', '2031-00001');
        $this->assertSame([self::ONE.' · 110-05.01 · Contrato 1 · RUSD RUSD-1', self::TWO.' · 110-05.01 · Contrato 2 · RUSD RUSD-1'], $this->lastAudit()['attributes']['files']);
        $this->step('publish', ['date' => self::DUE, 'place' => 'https://entidad.example/inventario']);
        $this->assertSame(self::PUBLISHED_UNTIL, $this->elimination()->published_until->toDateString());
        $this->step('exclude', ['file' => self::TWO, 'reason' => 'Tiene un proceso judicial']);
        $this->assertSame(self::TWO.': Tiene un proceso judicial', $this->lastAudit()['attributes']['excluded_file']);
        $this->travelTo('2031-06-10 15:00:00');
        $this->step('approve', ['date' => '2031-06-10', 'record' => 'Acta 5']);
        $this->assertSame([], array_filter($paths, fn (string $path): bool => ! Storage::disk('local')->exists($path)), 'Nothing is deleted before the execution.');

        $this->step('execute', ['method' => 'Picado y borrado']);

        $first = $this->catalogOf($this->keeper)->row($this->catalogOf($this->keeper)->find(self::ONE));
        $this->assertSame(['eliminated', 3, 1], [$first['status'], $first['folios'], $first['electronic_count']], 'Its record stays.');
        $this->assertSame(ArchiveFileStatus::Closed, $this->file(self::TWO)->status);
        $this->assertSame([false, false, true, true], array_map(fn (string $path): bool => Storage::disk('local')->exists($path), $paths), 'The withdrawn document goes too; the excluded file keeps its own.');
        $this->assertSame('2', $this->lastAudit()['attributes']['deleted_documents']);
        $this->get(route(self::ROUTE.'show', '2031-00001'))->assertOk()->assertInertia(fn ($page) => $page
            ->where('elimination.status', 'executed')->where('elimination.record_number', 'Acta 5')->where('elimination.files_count', 1)->where('elimination.pending_deletion', 0)
            ->where('elimination.files.1.excluded_reason', 'Tiene un proceso judicial')->where('elimination.schedules.0.registry_number', 'RUSD-1'));

        foreach (['record', 'inventory'] as $print) {
            $this->get(route(self::ROUTE.$print, '2031-00001'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
    }

    public function test_only_files_whose_retention_is_over_are_proposed(): void
    {
        $this->assertSame([self::ONE, self::TWO], $this->candidates());
        $this->assertRefused('no se puede eliminar', fn () => $this->propose(['2026-00003']));
        $this->assertRefused('por lo menos un expediente', fn () => $this->propose([]));
        $this->file(self::ONE)->update(['disposition' => 'CT']);
        $this->assertRefused('no se puede eliminar', fn () => $this->propose([self::ONE]));

        $this->travelTo('2031-03-09 15:00:00');
        $this->assertSame([], $this->candidates());
    }

    public function test_a_table_without_registry_does_not_eliminate(): void
    {
        RetentionSchedule::query()->update(['registry_number' => null]);

        $this->get(route(self::ROUTE.'create'))->assertOk()->assertInertia(fn ($page) => $page->has('files', 2)->where('files.0.registry_number', ''));
        $this->assertRefused('sin registro en el RUSD', fn () => $this->propose([self::ONE]));
    }

    public function test_the_committee_approves_after_the_sixty_business_days(): void
    {
        $writer = $this->eliminationWriterOf($this->keeper);
        $elimination = $this->propose([self::ONE]);

        $this->assertRefused('está propuesta: ese paso no corresponde', fn () => $writer->approve($elimination, 'Acta 5', self::DUE));
        $this->assertRefused('entre la propuesta y hoy', fn () => $writer->publish($elimination, '2031-03-11', 'web'));
        $this->assertRefused('entre la propuesta y hoy', fn () => $writer->publish($elimination, '2031-03-09', 'web'));
        $writer->publish($elimination, self::DUE, 'web');
        $this->travelTo('2031-06-10 15:00:00');
        $this->assertRefused('60 días hábiles', fn () => $writer->approve($elimination, 'Acta 5', self::PUBLISHED_UNTIL));
        $this->assertRefused('no puede ser futura', fn () => $writer->approve($elimination, 'Acta 5', '2031-06-11'));
        $this->assertRefused('ese paso no corresponde', fn () => $writer->execute($elimination, 'Picado'));
        $this->assertSame(ArchiveFileStatus::Closed, $this->file(self::ONE)->status);
    }

    public function test_the_observations_are_answered_before_the_approval(): void
    {
        $writer = $this->eliminationWriterOf($this->keeper);
        $elimination = $this->propose([self::ONE]);
        $writer->publish($elimination, self::DUE, 'web');
        $this->travelTo('2031-06-10 15:00:00');
        $this->assertRefused('posterior a la publicación', fn () => $writer->observe($elimination, '2031-03-09', 'Veeduría', 'Antes'));
        $this->step('observe', ['date' => '2031-04-01', 'person' => 'Veeduría', 'text' => 'Tiene valor histórico']);

        $this->assertRefused('sin responder', fn () => $writer->approve($elimination, 'Acta 5', '2031-06-10'));
        $this->postJson(route(self::ROUTE.'answer', ['2031-00001', $elimination->observations()->sole()->id]), ['text' => 'Se revisó y no lo tiene'])->assertOk();
        $this->assertSame('Veeduría: Se revisó y no lo tiene', $this->lastAudit()['attributes']['answer']);
        $writer->approve($elimination, 'Acta 5', '2031-06-10');
        $this->assertSame(ArchiveEliminationStatus::Approved, $this->elimination()->status);
        $this->get(route(self::ROUTE.'record', $elimination))->assertOk();
    }

    public function test_an_elimination_without_files_left_is_not_approved(): void
    {
        $writer = $this->eliminationWriterOf($this->keeper);
        $elimination = $this->propose([self::ONE]);
        $writer->publish($elimination, self::DUE, 'web');
        $writer->exclude($elimination, self::ONE, 'Se conserva');
        $this->travelTo('2031-06-10 15:00:00');

        $this->assertRefused('no está en esta eliminación', fn () => $writer->exclude($elimination, self::ONE, 'Otra vez'));
        $this->assertRefused('anule la eliminación', fn () => $writer->approve($elimination, 'Acta 5', '2031-06-10'));
    }

    public function test_a_lent_file_is_not_eliminated(): void
    {
        $elimination = $this->approved();
        $loans = $this->loanWriterOf($this->keeper);
        $loans->deliver($loans->request(self::ONE, '200', 'Consulta', '2031-06-30'), '2031-06-30');

        $this->assertRefused('está prestado', fn () => $this->eliminationWriterOf($this->keeper)->execute($elimination, 'Picado'));
        $this->assertSame(ArchiveEliminationStatus::Approved, $this->elimination()->status);
    }

    public function test_a_proposed_file_enters_nothing_else_until_it_is_annulled(): void
    {
        $elimination = $this->propose([self::ONE]);
        $transferable = fn (): array => $this->transfersOf($this->keeper)->candidates(TransferKind::Secondary, 2)->pluck('number')->all();

        $this->assertSame([[self::TWO], [self::TWO]], [$this->candidates(), $transferable()]);
        $this->assertRefused('está en la eliminación 2031-00001', fn () => $this->propose([self::ONE]));
        $this->assertRefused('está en la eliminación', fn () => $this->transferWriterOf($this->keeper)->send(TransferKind::Secondary, 2, [self::ONE], ''));
        $this->file(self::ONE)->update(['stage' => 'management']);
        $this->assertRefused('está en la eliminación', fn () => $this->writerOf($this->luis)->reopen($this->file(self::ONE), 'Falta uno'));
        $this->file(self::ONE)->update(['stage' => 'central']);

        $this->step('annul', ['reason' => 'Se revisará la muestra']);
        $this->assertSame(['annulled', 'Se revisará la muestra'], [$this->lastAudit()['attributes']['status'], $this->lastAudit()['attributes']['annulment_reason']]);
        $this->assertSame([[self::ONE, self::TWO], [self::ONE, self::TWO]], [$this->candidates(), $transferable()]);
        $this->get(route(self::ROUTE.'record', $elimination))->assertNotFound();
    }

    public function test_what_could_not_be_deleted_is_tried_again(): void
    {
        $elimination = $this->approved();
        $document = ArchiveDocument::query()->where('path', '!=', '')->whereRelation('file', 'number', self::ONE)->first();
        $path = $document->path;
        // The disk refuses a path outside of it.
        $document->update(['path' => '../outside.txt']);

        $this->assertSame(1, $this->eliminationWriterOf($this->keeper)->execute($elimination, 'Picado'));
        $this->get(route(self::ROUTE.'show', $elimination))->assertInertia(fn ($page) => $page->where('elimination.status', 'executed')->where('elimination.pending_deletion', 1));

        $document->update(['path' => $path]);
        $this->step('purge');
        $this->assertFalse(Storage::disk('local')->exists($path));
        $this->get(route(self::ROUTE.'show', $elimination))->assertInertia(fn ($page) => $page->where('elimination.pending_deletion', 0));
    }

    public function test_only_the_keeper_of_the_archive_writes_and_everybody_reads(): void
    {
        $elimination = $this->propose([self::ONE]);
        $office = $this->eliminationWriterOf($this->luis);

        foreach ([fn () => $office->propose([self::TWO], 'Espacio'), fn () => $office->annul($elimination, 'No'), fn () => $office->execute($elimination, 'Picado'), fn () => $office->purge($elimination)] as $write) {
            $this->assertRefused('Solo el encargado', $write);
        }

        $ana = $this->clerk('100');
        $this->actingAs($ana, 'office')->get(route(self::ROUTE.'index'))->assertOk()->assertInertia(fn ($page) => $page->where('eliminations.total', 1)->where('isKeeper', false));
        $this->get(route(self::ROUTE.'show', $elimination))->assertOk()->assertInertia(fn ($page) => $page->has('elimination.files', 0)->where('elimination.hidden', 1));
        $this->get(route(self::ROUTE.'record', $elimination))->assertNotFound();
        $this->get(route(self::ROUTE.'inventory', $elimination))->assertNotFound();
        $this->get(route(self::ROUTE.'create'))->assertInertia(fn ($page) => $page->has('files', 0));
    }

    /**
     * @param  array<string, string>  $data
     */
    private function step(string $name, array $data = []): void
    {
        $this->postJson(route(self::ROUTE.$name, '2031-00001'), $data)->assertOk();
    }

    /**
     * @param  list<string>  $files
     */
    private function propose(array $files): ArchiveElimination
    {
        return $this->eliminationWriterOf($this->keeper)->propose($files, 'Retención cumplida');
    }

    /** The file 1, on the day after the publication. */
    private function approved(): ArchiveElimination
    {
        $writer = $this->eliminationWriterOf($this->keeper);
        $elimination = $this->propose([self::ONE]);
        $writer->publish($elimination, self::DUE, 'web');
        $this->travelTo('2031-06-10 15:00:00');
        $writer->approve($elimination, 'Acta 5', '2031-06-10');

        return $elimination;
    }

    /**
     * @return list<string>
     */
    private function candidates(): array
    {
        return array_column($this->eliminationsOf($this->keeper)->candidateRows(), 'number');
    }

    private function elimination(): ArchiveElimination
    {
        return ArchiveElimination::query()->where('number', '2031-00001')->sole();
    }

    private function file(string $number): ArchiveFile
    {
        return ArchiveFile::query()->where('number', $number)->sole();
    }
}

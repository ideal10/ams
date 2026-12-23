<?php

namespace Tests\Office\Feature\Mipg\DocumentManagement\Concerns;

use App\Office\Models\Mipg\DocumentManagement\ArchiveFile;
use App\Office\Models\Mipg\DocumentManagement\RetentionSchedule;
use App\Office\Models\OfficeUser;
use App\Office\Services\Mipg\DocumentManagement\ArchiveAccess;
use App\Office\Services\Mipg\DocumentManagement\ArchiveEliminationCatalog;
use App\Office\Services\Mipg\DocumentManagement\ArchiveEliminationWriter;
use App\Office\Services\Mipg\DocumentManagement\ArchiveFileCatalog;
use App\Office\Services\Mipg\DocumentManagement\ArchiveFileWriter;
use App\Office\Services\Mipg\DocumentManagement\ArchiveLoanCatalog;
use App\Office\Services\Mipg\DocumentManagement\ArchiveLoanWriter;
use App\Office\Services\Mipg\DocumentManagement\ArchiveTransferCatalog;
use App\Office\Services\Mipg\DocumentManagement\ArchiveTransferWriter;
use App\Office\Services\Mipg\DocumentManagement\RetentionScheduleWriter;
use App\Office\Services\Mipg\DocumentManagement\RetentionSeriesRow;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use RuntimeException;
use Spatie\Activitylog\Models\Activity;

/**
 * What the archive tests start from. Today is 2026-12-22 in Colombia.
 */
trait BuildsArchive
{
    protected const string TODAY = '2026-12-22';

    protected function startOfArchive(): void
    {
        $this->enableDocumentManagement();
        $this->travelTo('2026-12-22 15:00:00');
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    protected static function seriesRow(array $changes = []): array
    {
        return [
            'dependency_code' => 2, 'office_code' => '110', 'series_code' => '05', 'series_name' => 'CONTRATOS', 'subseries_code' => '01', 'subseries_name' => 'Contratos de obra',
            'document_types' => ['Estudios previos', 'Contrato'], 'support' => 'hybrid', 'management_years' => 2, 'central_years' => 3, 'disposition' => 'S', 'procedure' => 'Muestra del 10%',
            ...$changes,
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    protected static function scheduleHeader(array $changes = []): array
    {
        return [
            'name' => 'TRD 2026', 'approval_act' => 'Acta 1', 'approval_date' => '2026-01-10', 'validation_act' => 'Acta 2', 'validation_date' => '2026-02-10',
            'registry_number' => null, 'registry_date' => null, 'notes' => null, ...$changes,
        ];
    }

    /**
     * @param  list<array<string, mixed>>|null  $rows
     * @param  array<string, mixed>  $header
     */
    protected function draftSchedule(?array $rows = null, array $header = []): RetentionSchedule
    {
        return app(RetentionScheduleWriter::class)->create(self::scheduleHeader($header), RetentionSeriesRow::list($rows ?? [self::seriesRow()]))->refresh();
    }

    /**
     * @param  list<array<string, mixed>>|null  $rows
     */
    protected function currentSchedule(?array $rows = null, string $from = '2026-04-01'): RetentionSchedule
    {
        $schedule = $this->draftSchedule($rows);
        app(RetentionScheduleWriter::class)->activate($schedule, $from);

        return $schedule->refresh();
    }

    protected function catalogOf(OfficeUser $user): ArchiveFileCatalog
    {
        return app()->make(ArchiveFileCatalog::class, ['access' => ArchiveAccess::of($user)]);
    }

    protected function writerOf(OfficeUser $user): ArchiveFileWriter
    {
        return app()->make(ArchiveFileWriter::class, ['access' => ArchiveAccess::of($user), 'catalog' => $this->catalogOf($user)]);
    }

    protected function loanWriterOf(OfficeUser $user): ArchiveLoanWriter
    {
        return app()->make(ArchiveLoanWriter::class, ['access' => ArchiveAccess::of($user)]);
    }

    protected function loansOf(OfficeUser $user): ArchiveLoanCatalog
    {
        return new ArchiveLoanCatalog(ArchiveAccess::of($user), $this->catalogOf($user));
    }

    protected function transfersOf(OfficeUser $user): ArchiveTransferCatalog
    {
        return app()->make(ArchiveTransferCatalog::class, ['access' => ArchiveAccess::of($user), 'files' => $this->catalogOf($user)]);
    }

    protected function transferWriterOf(OfficeUser $user): ArchiveTransferWriter
    {
        return app()->make(ArchiveTransferWriter::class, ['access' => ArchiveAccess::of($user), 'catalog' => $this->transfersOf($user)]);
    }

    protected function eliminationsOf(OfficeUser $user): ArchiveEliminationCatalog
    {
        return new ArchiveEliminationCatalog($this->catalogOf($user));
    }

    protected function eliminationWriterOf(OfficeUser $user): ArchiveEliminationWriter
    {
        return app()->make(ArchiveEliminationWriter::class, ['access' => ArchiveAccess::of($user), 'catalog' => $this->eliminationsOf($user)]);
    }

    /**
     * The form of a public file on paper, in the first series in force.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    protected function fileForm(array $changes = []): array
    {
        return [
            'series_id' => RetentionSchedule::query()->inForceOn(self::TODAY)->first()?->series()->value('id') ?? '', 'subject' => 'Contrato 15 de 2026', 'party_identification' => '',
            'support' => 'physical', 'access_level' => 'public', 'access_reason' => '', 'location_id' => null, 'folder' => '', 'notes' => '', 'opened_on' => '2026-02-01', ...$changes,
        ];
    }

    /**
     * @return array{type: string, name: string, date: string, folios: int, upload: null}
     */
    protected static function paper(string $name = 'Estudios', string $date = '2026-02-10', int $folios = 3): array
    {
        return ['type' => 'Estudios previos', 'name' => $name, 'date' => $date, 'folios' => $folios, 'upload' => null];
    }

    /**
     * @return array{type: string, name: string, date: string, folios: int, upload: UploadedFile}
     */
    protected static function electronic(string $name = 'Contrato', string $date = '2026-03-01'): array
    {
        return ['type' => 'Contrato', 'name' => $name, 'date' => $date, 'folios' => 0, 'upload' => UploadedFile::fake()->createWithContent("{$name}.txt", 'contenido')];
    }

    /**
     * A file closed on a day, with one paper document.
     *
     * @param  array<string, mixed>  $form
     */
    protected function closedFile(OfficeUser $user, string $day = self::TODAY, array $form = []): ArchiveFile
    {
        $writer = $this->writerOf($user);
        $file = $writer->create($this->fileForm($form));
        $writer->addDocuments($file, [self::paper()]);
        $writer->close($file, $this->catalogOf($user)->closingSeries($file, $day)['suggested'], $day);

        return $file->refresh();
    }

    protected function assertRefused(string $message, Closure $action): void
    {
        try {
            $action();
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }

        $this->fail("Expected: {$message}");
    }

    /**
     * What the last entry of the audit trail says changed.
     *
     * @return Collection<string, mixed>
     */
    protected function lastAudit(): Collection
    {
        return Activity::query()->latest('id')->firstOrFail()->attribute_changes;
    }
}

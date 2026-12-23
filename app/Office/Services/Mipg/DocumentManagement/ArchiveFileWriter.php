<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\AccessLevel;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveFileStatus;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveStage;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveSupport;
use App\Office\Exceptions\Mipg\DocumentManagement\DocumentManagementException;
use App\Office\Exceptions\Mipg\DocumentManagement\OrganizationUnavailable;
use App\Office\Models\Mipg\DocumentManagement\ArchiveDocument;
use App\Office\Models\Mipg\DocumentManagement\ArchiveFile;
use App\Office\Models\Mipg\DocumentManagement\ArchiveLocation;
use App\Office\Models\Mipg\DocumentManagement\RetentionSeries;
use App\Office\Services\Financiero\FinancieroOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Writes the files of the archive for the user of `ArchiveAccess`: opens
 * them, adds and withdraws documents while they are open, closes them, which
 * starts their retention, and gives access to them. Every change is one
 * transaction with its audit entry.
 *
 * @phpstan-type FileForm array{series_id: string, subject: string, party_identification: string, support: string, access_level: string, access_reason: string, location_id: string|null, folder: string, notes: string, opened_on: string}
 * @phpstan-type DocumentForm array{type: string, name: string, date: string, folios: int, upload: UploadedFile|null}
 */
class ArchiveFileWriter
{
    /** The documents an audit entry lists. */
    private const int AUDITED_DOCUMENTS = 100;

    public function __construct(
        private ArchiveAccess $access,
        private ArchiveFileCatalog $catalog,
        private ArchiveLocationTree $locations,
        private ArchiveStorage $storage,
        private ArchiveParties $parties,
        private ArchiveProcesses $processes,
        private FinancieroOrganization $organization,
    ) {}

    /**
     * @param  FileForm  $form
     *
     * @throws DocumentManagementException
     */
    public function create(array $form): ArchiveFile
    {
        $series = $this->series($form['series_id'], $this->catalog->openingSeries());
        $partyName = $form['party_identification'] === '' ? '' : $this->parties->nameOf($form['party_identification']);
        $this->assertLocation($form['location_id'], ArchiveStage::Management, null);

        return DB::transaction(function () use ($form, $series, $partyName): ArchiveFile {
            $year = (int) substr(ArchiveClock::today(), 0, 4);
            $sequence = (int) ArchiveFile::query()->where('year', $year)->lockForUpdate()->max('sequence') + 1;
            $file = new ArchiveFile([
                'year' => $year, 'sequence' => $sequence, 'number' => ArchiveFile::numberOf($year, $sequence), 'created_by' => $this->access->userId, 'party_name' => $partyName,
                ...self::seriesColumns($series), ...self::formColumns($form), 'support' => ArchiveSupport::from($form['support']),
            ]);
            $file->addAuditChanges($file->location_id === null ? [] : ['location' => ['old' => null, 'new' => $this->locations->path($file->location_id)]]);
            $file->save();

            return $file;
        });
    }

    /**
     * @param  int  $revision  the one the form was opened with
     * @param  FileForm  $form
     *
     * @throws DocumentManagementException
     */
    public function update(ArchiveFile $file, int $revision, array $form): void
    {
        $options = $this->catalog->openingSeries();
        $partyName = match ($form['party_identification']) {
            '' => '',
            $file->party_identification => $file->party_name,
            default => $this->parties->nameOf($form['party_identification']),
        };

        DB::transaction(function () use ($file, $revision, $form, $options, $partyName): void {
            $locked = $this->open($file);

            if ($locked->revision !== $revision) {
                throw new DocumentManagementException('file.changed_by_another');
            }

            $this->assertLocation($form['location_id'], ArchiveStage::Management, $locked->location_id);
            $this->auditPlace($locked, $form['location_id']);
            $locked->fill([
                ...($locked->retention_series_id === $form['series_id'] ? [] : self::seriesColumns($this->series($form['series_id'], $options))),
                ...self::formColumns($form), 'party_name' => $partyName, 'support' => $this->support($locked, ArchiveSupport::from($form['support'])), 'revision' => $revision + 1,
            ])->save();
            $locked->flushAuditChanges();
        });
    }

    /**
     * Moves the paper to another place, whatever the file's status: a closed
     * one is moved too.
     *
     * @throws DocumentManagementException
     */
    public function locate(ArchiveFile $file, ?string $locationId, string $folder): void
    {
        DB::transaction(function () use ($file, $locationId, $folder): void {
            $locked = $this->managed($file);

            if ($locked->status === ArchiveFileStatus::Eliminated) {
                throw new DocumentManagementException('file.eliminated');
            }

            if ($locked->stage !== ArchiveStage::Management && ! $this->access->isKeeper) {
                throw new DocumentManagementException('file.only_keeper_locates');
            }

            $this->processes->assertNotMoving($locked);
            $this->assertLocation($locationId, $locked->stage->places(), $locked->location_id);
            $this->auditPlace($locked, $locationId);
            $locked->fill(['location_id' => $locationId, 'folder' => $folder])->save();
            $locked->flushAuditChanges();
        });
    }

    /**
     * Adds documents to an open file, all or none, after the ones it has. A
     * file that receives paper and electronic documents becomes hybrid.
     *
     * @param  list<DocumentForm>  $documents  a paper one has no upload
     *
     * @throws DocumentManagementException
     */
    public function addDocuments(ArchiveFile $file, array $documents): void
    {
        // Nothing is stored for a file that will refuse it.
        DB::transaction(fn (): ArchiveFile => $this->open($file));
        $paths = [];

        try {
            $rows = array_map(function (array $document) use ($file, &$paths): array {
                $stored = $document['upload'] === null ? null : $this->storage->store($file, $document['upload']);
                $paths[] = $stored?->path;

                return [
                    'type' => $document['type'], 'name' => $document['name'], 'date' => $document['date'],
                    'support' => $stored === null ? ArchiveSupport::Physical : ArchiveSupport::Electronic, 'folios' => $stored === null ? $document['folios'] : 0,
                    'path' => $stored->path ?? '', 'original_name' => $stored->name ?? '', 'mime_type' => $stored->mimeType ?? '', 'size' => $stored->size ?? 0, 'sha256' => $stored->sha256 ?? '',
                ];
            }, $documents);

            DB::transaction(function () use ($file, $rows): void {
                $locked = $this->open($file);
                $position = (int) $locked->documents()->reorder()->max('position');

                foreach ($rows as $row) {
                    $locked->documents()->create([...$row, 'position' => ++$position, 'registered_by' => $this->access->userId]);
                }

                $locked->addAuditChanges(['documents' => ['old' => null, 'new' => $this->summary(array_values($rows), $position - count($rows))]]);
                $locked->fill(['support' => $this->support($locked, $locked->support), 'revision' => $locked->revision + 1])->save();
                $locked->flushAuditChanges();
            });
        } catch (Throwable $e) {
            $this->storage->delete(array_values(array_filter($paths)));

            throw $e;
        }
    }

    /**
     * Takes a document out of an open file. It stays listed with the reason,
     * and its electronic copy stays in the disk.
     *
     * @throws DocumentManagementException
     */
    public function withdraw(ArchiveFile $file, ArchiveDocument $document, string $reason): void
    {
        DB::transaction(function () use ($file, $document, $reason): void {
            $locked = $this->open($file);
            $found = $locked->documents()->lockForUpdate()->findOrFail($document->id);

            if ($found->isWithdrawn()) {
                throw new DocumentManagementException('document.already_withdrawn');
            }

            $found->update(['withdrawn_reason' => $reason]);
            $locked->addAuditChanges(['withdrawn_document' => ['old' => "{$found->position}. {$found->name}", 'new' => "Retirado: {$reason}"]]);
            $locked->update(['revision' => $locked->revision + 1]);
            $locked->flushAuditChanges();
        });
    }

    /**
     * Closes the file: from that day its retention counts, with the years and
     * the disposition the table in force gives the series (Acuerdo AGN 001 de
     * 2024, arts. 4.3.1.9 and 4.4.3).
     *
     * @param  string  $seriesId  the series in the table of that day
     * @param  string  $day  Y-m-d; it may be past, for paper already closed
     *
     * @throws DocumentManagementException
     */
    public function close(ArchiveFile $file, string $seriesId, string $day): void
    {
        $series = $this->series($seriesId, $this->catalog->closingSeries($file, $day)['series']);

        DB::transaction(function () use ($file, $series, $day): void {
            $locked = $this->open($file);
            $documents = $locked->documents()->where('withdrawn_reason', '')->lockForUpdate()->get();

            if ($documents->isEmpty()) {
                throw new DocumentManagementException('file.without_documents');
            }

            if ($day > ArchiveClock::today() || $day < $locked->opened_on->toDateString() || $day < $documents->max('date')->toDateString()) {
                throw new DocumentManagementException('file.closing_day');
            }

            foreach ($documents as $document) {
                if ($document->path !== '' && ! $this->storage->isIntact($document)) {
                    throw new DocumentManagementException('document.altered', ['position' => $document->position, 'name' => $document->name]);
                }
            }

            $managementUntil = CarbonImmutable::parse($day)->addYears($series->management_years);
            $locked->fill([
                ...self::seriesColumns($series),
                'status' => ArchiveFileStatus::Closed, 'closed_on' => $day,
                'management_years' => $series->management_years, 'central_years' => $series->central_years, 'disposition' => $series->disposition,
                'management_until' => $managementUntil, 'central_until' => $managementUntil->addYears($series->central_years),
                'index_hash' => self::indexHash($documents), 'revision' => $locked->revision + 1,
            ])->save();
        });
    }

    /**
     * Opens again a file that has not left the archive of its office.
     *
     * @throws DocumentManagementException
     */
    public function reopen(ArchiveFile $file, string $reason): void
    {
        DB::transaction(function () use ($file, $reason): void {
            $locked = $this->managed($file);

            if ($locked->status !== ArchiveFileStatus::Closed || $locked->stage !== ArchiveStage::Management) {
                throw new DocumentManagementException('file.not_reopened');
            }

            $this->processes->assertNotMoving($locked);
            $this->processes->assertNotDisposing($locked);
            $locked->addAuditChanges(['reopening_reason' => ['old' => null, 'new' => $reason]]);
            $locked->fill([
                'status' => ArchiveFileStatus::Open, 'closed_on' => null, 'management_years' => null, 'central_years' => null, 'disposition' => null,
                'management_until' => null, 'central_until' => null, 'index_hash' => '', 'revision' => $locked->revision + 1,
            ])->save();
        });
    }

    /**
     * Lets an employee read the file.
     *
     * @throws DocumentManagementException|OrganizationUnavailable
     */
    public function grant(ArchiveFile $file, string $identificationNumber): void
    {
        $name = $this->organization->personName($identificationNumber) ?? throw new DocumentManagementException('file.employee_unknown');

        DB::transaction(function () use ($file, $identificationNumber, $name): void {
            $locked = $this->managed($file);

            if ($locked->grants()->where('identification_number', $identificationNumber)->exists()) {
                throw new DocumentManagementException('file.already_granted');
            }

            $locked->grants()->create(['identification_number' => $identificationNumber, 'name' => $name, 'granted_by' => $this->access->userId]);
            $locked->addAuditChanges(['access' => ['old' => null, 'new' => "{$identificationNumber} {$name}"]]);
            $locked->flushAuditChanges();
        });
    }

    /**
     * @throws DocumentManagementException
     */
    public function revoke(ArchiveFile $file, string $identificationNumber): void
    {
        DB::transaction(function () use ($file, $identificationNumber): void {
            $locked = $this->managed($file);
            $grant = $locked->grants()->where('identification_number', $identificationNumber)->first() ?? throw new DocumentManagementException('file.not_granted');
            $grant->delete();
            $locked->addAuditChanges(['access' => ['old' => "{$identificationNumber} {$grant->name}", 'new' => null]]);
            $locked->flushAuditChanges();
        });
    }

    /**
     * What identifies the content of the index: it changes when any document
     * does.
     *
     * @param  Collection<int, ArchiveDocument>  $documents
     */
    private static function indexHash(Collection $documents): string
    {
        return hash('sha256', $documents->map(fn (ArchiveDocument $document): string => implode('|', [
            $document->position, $document->type, $document->name, $document->date->toDateString(), $document->support->value, $document->folios, $document->mime_type, $document->size, $document->sha256,
        ]))->implode("\n"));
    }

    /**
     * The support chosen, or hybrid when the documents say otherwise.
     */
    private function support(ArchiveFile $file, ArchiveSupport $chosen): ArchiveSupport
    {
        return $file->documents()->where('withdrawn_reason', '')->where('support', '!=', $chosen)->exists() ? ArchiveSupport::Hybrid : $chosen;
    }

    /**
     * @param  Collection<string, RetentionSeries>  $options
     *
     * @throws DocumentManagementException
     */
    private function series(string $id, Collection $options): RetentionSeries
    {
        return $options->get($id) ?? throw new DocumentManagementException('file.series_unknown');
    }

    /**
     * @return array<string, mixed>
     */
    private static function seriesColumns(RetentionSeries $series): array
    {
        return [
            'retention_series_id' => $series->id, 'series_code' => $series->fullCode(), 'series_name' => $series->fullName(),
            'dependency_code' => $series->dependency_code, 'dependency_name' => $series->dependency_name,
        ];
    }

    /**
     * @param  FileForm  $form
     * @return array<string, mixed>
     */
    private static function formColumns(array $form): array
    {
        return [
            'subject' => $form['subject'], 'party_identification' => $form['party_identification'], 'access_level' => AccessLevel::from($form['access_level']), 'access_reason' => $form['access_reason'],
            'location_id' => $form['location_id'], 'folder' => $form['folder'], 'notes' => $form['notes'], 'opened_on' => $form['opened_on'],
        ];
    }

    /**
     * @param  string|null  $current  where it is now, which may no longer be active
     *
     * @throws DocumentManagementException
     */
    private function assertLocation(?string $id, ArchiveStage $archive, ?string $current): void
    {
        if ($id !== null && $id !== $current && ! ArchiveLocation::query()->whereKey($id)->where('archive', $archive)->where('is_active', true)->exists()) {
            throw new DocumentManagementException('file.wrong_location');
        }
    }

    private function auditPlace(ArchiveFile $file, ?string $id): void
    {
        if ($file->location_id !== $id) {
            $file->addAuditChanges(['location' => ['old' => $this->locations->path($file->location_id), 'new' => $this->locations->path($id)]]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<string>
     */
    private function summary(array $rows, int $position): array
    {
        $lines = array_map(fn (array $row, int $index): string => sprintf(
            '%d. %s: %s, %s, %s', $position + $index + 1, $row['type'], $row['name'], $row['date'], $row['path'] === '' ? "{$row['folios']} folios" : $row['original_name'],
        ), $rows, array_keys($rows));
        $left = count($lines) - self::AUDITED_DOCUMENTS;

        return $left > 0 ? [...array_slice($lines, 0, self::AUDITED_DOCUMENTS), "Y {$left} más."] : $lines;
    }

    /**
     * The file, locked, open and managed by the user.
     *
     * @throws DocumentManagementException
     */
    private function open(ArchiveFile $file): ArchiveFile
    {
        $locked = $this->managed($file);

        return $locked->isOpen() ? $locked : throw new DocumentManagementException('file.not_open');
    }

    /**
     * @throws DocumentManagementException
     */
    private function managed(ArchiveFile $file): ArchiveFile
    {
        $locked = ArchiveFile::query()->lockForUpdate()->find($file->id);

        return $locked !== null && $this->access->manages($locked) ? $locked : throw new DocumentManagementException('file.not_managed');
    }
}

<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\ArchiveEliminationStatus;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveFileStatus;
use App\Office\Exceptions\Mipg\DocumentManagement\DocumentManagementException;
use App\Office\Models\Mipg\DocumentManagement\ArchiveElimination;
use App\Office\Models\Mipg\DocumentManagement\ArchiveFile;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Takes an elimination of files through the steps of the Acuerdo AGN 001 de
 * 2024, art. 4.5.4: proposal, publication of the inventory for 60 business
 * days, answer to the observations, approval of the committee and execution.
 * Whole files are eliminated, never single documents. Only the keeper of the
 * archive does it.
 */
class ArchiveEliminationWriter
{
    public const int PUBLICATION_DAYS = 60;

    public function __construct(
        private ArchiveAccess $access,
        private ArchiveEliminationCatalog $catalog,
        private ArchiveProcesses $processes,
        private ArchiveLocationTree $locations,
        private ArchiveStorage $storage,
    ) {}

    /**
     * @param  list<string>  $numbers  of the files
     *
     * @throws DocumentManagementException
     */
    public function propose(array $numbers, string $reason): ArchiveElimination
    {
        $this->assertKeeper();

        return DB::transaction(function () use ($numbers, $reason): ArchiveElimination {
            $files = $this->processes->lock($numbers);

            foreach ($files as $file) {
                $this->processes->assertNotMoving($file);
                $this->processes->assertNotDisposing($file);
                $this->processes->assertNotLent($file);
            }

            // Read after locking them, so that nobody changes what makes them eligible.
            $eligible = $this->catalog->candidates()->whereIn('archive_files.id', $files->modelKeys())->get()->keyBy('id');

            foreach ($files as $file) {
                $found = $eligible[$file->id] ?? throw new DocumentManagementException('elimination.not_eligible', ['file' => $file->number]);

                if ((string) $found->series->schedule->registry_number === '') {
                    throw new DocumentManagementException('elimination.without_registry', ['file' => $file->number]);
                }
            }

            $year = (int) substr(ArchiveClock::today(), 0, 4);
            $sequence = (int) ArchiveElimination::query()->where('year', $year)->lockForUpdate()->max('sequence') + 1;
            $elimination = new ArchiveElimination(['year' => $year, 'sequence' => $sequence, 'number' => ArchiveFile::numberOf($year, $sequence), 'reason' => $reason, 'proposed_by' => $this->access->userId]);
            $elimination->addAuditChanges(['files' => ['old' => null, 'new' => $eligible->map(fn (ArchiveFile $file): string => "{$file->number} · {$file->series_code} · {$file->subject} · RUSD {$file->series->schedule->registry_number}")->values()->all()]]);
            $elimination->save();
            $elimination->items()->createMany($files->map(fn (ArchiveFile $file): array => ['archive_file_id' => $file->id, 'box' => $this->locations->box($file->location_id), 'folder' => $file->folder])->all());

            return $elimination;
        });
    }

    /**
     * Records where and since when the inventory is published; it stays 60
     * business days.
     *
     * @param  string  $day  Y-m-d
     * @param  string  $place  its address in the website of the entity
     *
     * @throws DocumentManagementException
     */
    public function publish(ArchiveElimination $elimination, string $day, string $place): void
    {
        $this->change($elimination, [ArchiveEliminationStatus::Proposed], function (ArchiveElimination $elimination) use ($day, $place): void {
            if ($day > ArchiveClock::today() || $day < substr(ArchiveClock::moment($elimination->created_at), 0, 10)) {
                throw new DocumentManagementException('elimination.publication_day');
            }

            $elimination->update([
                'status' => ArchiveEliminationStatus::Published, 'published_from' => $day, 'published_until' => ColombianHolidays::addBusinessDays($day, self::PUBLICATION_DAYS), 'published_at_place' => $place,
            ]);
        });
    }

    /**
     * An observation to the published inventory. Until it is answered the
     * elimination is not approved.
     *
     * @param  string  $day  Y-m-d
     *
     * @throws DocumentManagementException
     */
    public function observe(ArchiveElimination $elimination, string $day, string $person, string $text): void
    {
        $this->change($elimination, [ArchiveEliminationStatus::Published], function (ArchiveElimination $elimination) use ($day, $person, $text): void {
            if ($day < $elimination->published_from->toDateString() || $day > ArchiveClock::today()) {
                throw new DocumentManagementException('elimination.observation_day');
            }

            $elimination->observations()->create(['date' => $day, 'person' => $person, 'text' => $text, 'registered_by' => $this->access->userId]);
            $this->audit($elimination, 'observation', null, "{$day} · {$person}: {$text}");
        });
    }

    /**
     * @param  string  $observationId  of the elimination
     *
     * @throws DocumentManagementException
     */
    public function answer(ArchiveElimination $elimination, string $observationId, string $text): void
    {
        $this->change($elimination, [ArchiveEliminationStatus::Published], function (ArchiveElimination $elimination) use ($observationId, $text): void {
            $observation = $elimination->observations()->lockForUpdate()->findOrFail($observationId);
            $before = $observation->answer;
            $observation->update(['answer' => $text]);
            $this->audit($elimination, 'answer', $before === '' ? null : $before, "{$observation->person}: {$text}");
        });
    }

    /**
     * Takes a file out before the approval: it keeps being in the archive.
     *
     * @throws DocumentManagementException
     */
    public function exclude(ArchiveElimination $elimination, string $fileNumber, string $reason): void
    {
        $this->change($elimination, [ArchiveEliminationStatus::Proposed, ArchiveEliminationStatus::Published], function (ArchiveElimination $elimination) use ($fileNumber, $reason): void {
            $item = $elimination->items()->where('excluded_reason', '')->whereHas('file', fn (Builder $file): Builder => $file->where('number', $fileNumber))->lockForUpdate()->first();

            if ($item === null) {
                throw new DocumentManagementException('elimination.file_missing');
            }

            $item->update(['excluded_reason' => $reason]);
            $this->audit($elimination, 'excluded_file', null, "{$fileNumber}: {$reason}");
        });
    }

    /**
     * The record of the committee, once the publication is over.
     *
     * @param  string  $day  Y-m-d, of the record
     *
     * @throws DocumentManagementException
     */
    public function approve(ArchiveElimination $elimination, string $record, string $day): void
    {
        $this->change($elimination, [ArchiveEliminationStatus::Published], function (ArchiveElimination $elimination) use ($record, $day): void {
            $until = $elimination->published_until->toDateString();

            if ($day <= $until || $day > ArchiveClock::today()) {
                throw new DocumentManagementException('elimination.record_day', ['until' => $until, 'days' => self::PUBLICATION_DAYS]);
            }

            if ($elimination->observations()->where('answer', '')->exists()) {
                throw new DocumentManagementException('elimination.unanswered');
            }

            if ($this->included($elimination)->isEmpty()) {
                throw new DocumentManagementException('elimination.all_excluded');
            }

            $elimination->update(['status' => ArchiveEliminationStatus::Approved, 'record_number' => $record, 'record_date' => $day]);
        });
    }

    /**
     * Eliminates the files: their record, the list of their documents and the
     * inventory stay; the electronic documents are deleted from the disk once
     * everything is saved.
     *
     * @param  string  $method  how the paper was destroyed and the files deleted
     * @return int how many electronic documents could not be deleted: see purge()
     *
     * @throws DocumentManagementException
     */
    public function execute(ArchiveElimination $elimination, string $method): int
    {
        $this->change($elimination, [ArchiveEliminationStatus::Approved], function (ArchiveElimination $elimination) use ($method): void {
            $eliminated = [];

            foreach ($this->included($elimination) as $file) {
                $this->processes->assertNotLent($file);
                $this->processes->assertNotMoving($file);

                if ($file->status !== ArchiveFileStatus::Closed) {
                    throw new DocumentManagementException('elimination.not_closed', ['file' => $file->number]);
                }

                $eliminated[] = "{$file->number} · {$file->series_code} · {$file->subject}";
                $file->addAuditChanges(['elimination' => ['old' => null, 'new' => $elimination->number]]);
                $file->update(['status' => ArchiveFileStatus::Eliminated, 'location_id' => null, 'revision' => $file->revision + 1]);
            }

            $elimination->addAuditChanges(['files' => ['old' => null, 'new' => $eliminated]]);
            $elimination->update(['status' => ArchiveEliminationStatus::Executed, 'method' => $method, 'finished_by' => $this->access->userId, 'finished_at' => now()]);
        });

        return $this->purge($elimination);
    }

    /**
     * Deletes from the disk the electronic documents that remain of an
     * executed elimination. The disk cannot be rolled back, so what is gone is
     * recorded as soon as it is.
     *
     * @return int how many are still there
     *
     * @throws DocumentManagementException
     */
    public function purge(ArchiveElimination $elimination): int
    {
        $this->assertKeeper();
        $documents = $this->catalog->pendingDeletion($elimination)->get();

        if ($documents->isEmpty()) {
            return 0;
        }

        $failed = [];

        foreach ($documents as $document) {
            if ($this->storage->delete([$document->path]) === []) {
                $document->update(['path' => '']);
            } else {
                $failed[] = $document->path;
            }
        }

        $this->audit($elimination->refresh(), 'deleted_documents', null, count($documents) - count($failed).($failed === [] ? '' : ', sin borrar '.count($failed)));

        return count($failed);
    }

    /**
     * Gives it up before its execution: the files stay in the archive.
     *
     * @throws DocumentManagementException
     */
    public function annul(ArchiveElimination $elimination, string $reason): void
    {
        $this->change($elimination, ArchiveEliminationStatus::ACTIVE, function (ArchiveElimination $elimination) use ($reason): void {
            $elimination->update(['status' => ArchiveEliminationStatus::Annulled, 'annulment_reason' => $reason, 'finished_by' => $this->access->userId, 'finished_at' => now()]);
        });
    }

    /**
     * Runs a step with the elimination locked, when it is in one of the
     * statuses.
     *
     * @param  list<ArchiveEliminationStatus>  $statuses
     * @param  Closure(ArchiveElimination): void  $write
     *
     * @throws DocumentManagementException
     */
    private function change(ArchiveElimination $elimination, array $statuses, Closure $write): void
    {
        $this->assertKeeper();

        DB::transaction(function () use ($elimination, $statuses, $write): void {
            $locked = ArchiveElimination::query()->lockForUpdate()->findOrFail($elimination->id);

            if (! in_array($locked->status, $statuses, true)) {
                throw new DocumentManagementException('elimination.wrong_step', ['status' => mb_strtolower($locked->status->label())]);
            }

            $write($locked);
        });
    }

    /**
     * The files that were not excluded, locked.
     *
     * @return Collection<int, ArchiveFile>
     */
    private function included(ArchiveElimination $elimination): Collection
    {
        return ArchiveFile::query()->whereIn('id', $elimination->items()->where('excluded_reason', '')->pluck('archive_file_id'))->orderBy('id')->lockForUpdate()->get();
    }

    /** What changes no column of the elimination, in its audit trail. */
    private function audit(ArchiveElimination $elimination, string $key, ?string $old, string $new): void
    {
        $elimination->addAuditChanges([$key => ['old' => $old, 'new' => $new]]);
        $elimination->flushAuditChanges();
    }

    /**
     * @throws DocumentManagementException
     */
    private function assertKeeper(): void
    {
        if (! $this->access->isKeeper) {
            throw new DocumentManagementException('elimination.only_keeper');
        }
    }
}

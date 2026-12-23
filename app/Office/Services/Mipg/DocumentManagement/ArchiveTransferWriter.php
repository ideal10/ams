<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\ArchiveStage;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveTransferStatus;
use App\Office\Enums\Mipg\DocumentManagement\TransferKind;
use App\Office\Exceptions\Mipg\DocumentManagement\DocumentManagementException;
use App\Office\Models\Mipg\DocumentManagement\ArchiveFile;
use App\Office\Models\Mipg\DocumentManagement\ArchiveLocation;
use App\Office\Models\Mipg\DocumentManagement\ArchiveTransfer;
use Illuminate\Support\Facades\DB;

/**
 * Sends the files whose years are over to the next archive, which checks them
 * one by one: the accepted ones change stage, the others go back.
 *
 * @phpstan-type Answer array{is_accepted: bool, reason: string, location_id: string|null, folder: string}
 */
class ArchiveTransferWriter
{
    public function __construct(private ArchiveAccess $access, private ArchiveTransferCatalog $catalog, private ArchiveProcesses $processes, private ArchiveLocationTree $locations) {}

    /**
     * @param  list<string>  $numbers  of the files
     *
     * @throws DocumentManagementException
     */
    public function send(TransferKind $kind, int $dependency, array $numbers, string $notes): ArchiveTransfer
    {
        return DB::transaction(function () use ($kind, $dependency, $numbers, $notes): ArchiveTransfer {
            $files = $this->processes->lock($numbers);

            foreach ($files as $file) {
                $this->processes->assertNotMoving($file);
                $this->processes->assertNotDisposing($file);
                $this->processes->assertNotLent($file);
                $this->processes->assertIntact($file);
            }

            // Read after locking them, so that nobody changes what makes them eligible.
            $eligible = $this->catalog->candidates($kind, $dependency)->whereIn('archive_files.id', $files->modelKeys())->pluck('archive_files.id')->all();

            foreach ($files as $file) {
                if (! in_array($file->id, $eligible, true)) {
                    throw new DocumentManagementException('transfer.not_eligible', ['file' => $file->number]);
                }
            }

            $year = (int) substr(ArchiveClock::today(), 0, 4);
            $sequence = (int) ArchiveTransfer::query()->where('year', $year)->lockForUpdate()->max('sequence') + 1;
            $transfer = new ArchiveTransfer([
                'year' => $year, 'sequence' => $sequence, 'number' => ArchiveFile::numberOf($year, $sequence), 'kind' => $kind,
                'dependency_code' => $dependency, 'dependency_name' => $files->first()->dependency_name, 'notes' => $notes, 'sent_by' => $this->access->userId,
            ]);
            $transfer->addAuditChanges(['files' => ['old' => null, 'new' => $files->map(fn (ArchiveFile $file): string => "{$file->number} · {$file->series_code} · {$file->subject}")->values()->all()]]);
            $transfer->save();
            $transfer->items()->createMany($files->map(fn (ArchiveFile $file): array => ['archive_file_id' => $file->id])->all());

            return $transfer;
        });
    }

    /**
     * Receives it: every file needs an answer, and at least one is accepted.
     *
     * @param  array<string, Answer>  $answers  by the number of the file
     *
     * @throws DocumentManagementException
     */
    public function receive(ArchiveTransfer $transfer, array $answers, string $note): void
    {
        if (! $this->access->isKeeper) {
            throw new DocumentManagementException('transfer.only_keeper');
        }

        DB::transaction(function () use ($transfer, $answers, $note): void {
            $transfer = $this->pending($transfer);
            $items = $transfer->items()->get()->keyBy('archive_file_id');
            $places = ArchiveLocation::query()->where('archive', ArchiveStage::Central)->where('is_active', true)->pluck('id')->all();
            $results = [];
            $accepted = 0;

            foreach (ArchiveFile::query()->whereIn('id', $items->keys())->orderBy('id')->lockForUpdate()->get() as $file) {
                $answer = $answers[$file->number] ?? throw new DocumentManagementException('transfer.without_answer', ['file' => $file->number]);

                if (! $answer['is_accepted']) {
                    if ($answer['reason'] === '') {
                        throw new DocumentManagementException('transfer.without_reason', ['file' => $file->number]);
                    }

                    $items[$file->id]->update(['is_accepted' => false, 'reason' => $answer['reason']]);
                    $results[] = "{$file->number}: devuelto, {$answer['reason']}";

                    continue;
                }

                $this->processes->assertNotLent($file);
                $this->processes->assertIntact($file);
                $location = $file->hasPaper() ? $answer['location_id'] : null;
                $folder = $file->hasPaper() ? $answer['folder'] : '';

                if ($location !== null && ! in_array($location, $places, true)) {
                    throw new DocumentManagementException('file.wrong_location');
                }

                $items[$file->id]->update(['is_accepted' => true, 'location_id' => $location, 'folder' => $folder]);
                $this->move($file, $transfer->kind->stage(), $location, $folder);
                $results[] = "{$file->number}: aceptado".($location === null ? '' : ", {$this->locations->path($location)}").($folder === '' ? '' : ", carpeta {$folder}");
                $accepted++;
            }

            if ($accepted === 0) {
                throw new DocumentManagementException('transfer.none_accepted');
            }

            $transfer->addAuditChanges(['files' => ['old' => null, 'new' => $results]]);
            $this->finish($transfer, ArchiveTransferStatus::Received, $note);
        });
    }

    /**
     * Leaves the files where they were.
     *
     * @throws DocumentManagementException
     */
    public function annul(ArchiveTransfer $transfer, string $reason): void
    {
        DB::transaction(function () use ($transfer, $reason): void {
            $transfer = $this->pending($transfer);

            if (! $this->catalog->sends($transfer->kind, $transfer->dependency_code)) {
                throw new DocumentManagementException('transfer.not_annulled');
            }

            $this->finish($transfer, ArchiveTransferStatus::Annulled, $reason);
        });
    }

    private function move(ArchiveFile $file, ArchiveStage $stage, ?string $location, string $folder): void
    {
        if ($file->location_id !== $location) {
            $file->addAuditChanges(['location' => ['old' => $this->locations->path($file->location_id), 'new' => $this->locations->path($location)]]);
        }

        $file->update(['stage' => $stage, 'location_id' => $location, 'folder' => $folder, 'revision' => $file->revision + 1]);
    }

    private function finish(ArchiveTransfer $transfer, ArchiveTransferStatus $status, string $note): void
    {
        $transfer->update(['status' => $status, 'finishing_note' => $note, 'finished_by' => $this->access->userId, 'finished_at' => now()]);
    }

    /**
     * @throws DocumentManagementException
     */
    private function pending(ArchiveTransfer $transfer): ArchiveTransfer
    {
        $locked = ArchiveTransfer::query()->lockForUpdate()->findOrFail($transfer->id);

        return $locked->status === ArchiveTransferStatus::Sent ? $locked : throw new DocumentManagementException('transfer.finished');
    }
}

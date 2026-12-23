<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\ArchiveEliminationStatus;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveLoanStatus;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveTransferStatus;
use App\Office\Exceptions\Mipg\DocumentManagement\DocumentManagementException;
use App\Office\Models\Mipg\DocumentManagement\ArchiveDocument;
use App\Office\Models\Mipg\DocumentManagement\ArchiveElimination;
use App\Office\Models\Mipg\DocumentManagement\ArchiveFile;
use App\Office\Models\Mipg\DocumentManagement\ArchiveLoan;
use App\Office\Models\Mipg\DocumentManagement\ArchiveTransfer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What a file is in the middle of, which stops it from entering something
 * else. Its checks run inside the transaction that locked the file.
 */
class ArchiveProcesses
{
    public function __construct(private ArchiveStorage $storage) {}

    /**
     * The files chosen for a process, locked in the same order by all of them.
     *
     * @param  list<string>  $numbers
     * @return Collection<int, ArchiveFile>
     *
     * @throws DocumentManagementException
     */
    public function lock(array $numbers): Collection
    {
        $numbers = array_values(array_unique($numbers));

        if ($numbers === []) {
            throw new DocumentManagementException('process.none_chosen');
        }

        // Its inventory has to be printed.
        if (count($numbers) > ArchivePdf::MAX_FILES) {
            throw new DocumentManagementException('process.too_many', ['max' => ArchivePdf::MAX_FILES]);
        }

        $files = ArchiveFile::query()->whereIn('number', $numbers)->orderBy('id')->lockForUpdate()->get();

        return $files->count() === count($numbers) ? $files : throw new DocumentManagementException('process.unknown');
    }

    /**
     * @throws DocumentManagementException
     */
    public function assertNotMoving(ArchiveFile $file): void
    {
        $transfer = ArchiveTransfer::query()->where('status', ArchiveTransferStatus::Sent)
            ->whereHas('items', fn (Builder $items): Builder => $items->where('archive_file_id', $file->id))->first();

        if ($transfer !== null) {
            throw new DocumentManagementException('process.moving', ['file' => $file->number, 'transfer' => $transfer->number]);
        }
    }

    /**
     * @throws DocumentManagementException
     */
    public function assertNotDisposing(ArchiveFile $file): void
    {
        $elimination = ArchiveElimination::query()->whereIn('status', ArchiveEliminationStatus::ACTIVE)
            ->whereHas('items', fn (Builder $items): Builder => $items->where('archive_file_id', $file->id)->where('excluded_reason', ''))->first();

        if ($elimination !== null) {
            throw new DocumentManagementException('process.disposing', ['file' => $file->number, 'elimination' => $elimination->number]);
        }
    }

    /**
     * @throws DocumentManagementException
     */
    public function assertNotLent(ArchiveFile $file): void
    {
        $loan = ArchiveLoan::query()->where('archive_file_id', $file->id)->where('status', ArchiveLoanStatus::Delivered)->first();

        if ($loan !== null) {
            throw new DocumentManagementException('process.lent', ['file' => $file->number, 'loan' => $loan->number]);
        }
    }

    /**
     * Every electronic document is in the disk as it was stored.
     *
     * @throws DocumentManagementException
     */
    public function assertIntact(ArchiveFile $file): void
    {
        $file->documents()->where('path', '!=', '')->where('withdrawn_reason', '')->get()->each(function (ArchiveDocument $document) use ($file): void {
            if (! $this->storage->isIntact($document)) {
                throw new DocumentManagementException('process.altered', ['file' => $file->number, 'position' => $document->position, 'name' => $document->name]);
            }
        });
    }
}

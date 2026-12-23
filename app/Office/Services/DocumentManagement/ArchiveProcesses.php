<?php

namespace App\Office\Services\DocumentManagement;

use App\Office\Enums\DocumentManagement\ArchiveLoanStatus;
use App\Office\Exceptions\DocumentManagement\DocumentManagementException;
use App\Office\Models\DocumentManagement\ArchiveFile;
use App\Office\Models\DocumentManagement\ArchiveLoan;

/**
 * What a file is in the middle of, which stops it from entering something
 * else. Its checks run inside the transaction that locked the file.
 */
class ArchiveProcesses
{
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
}

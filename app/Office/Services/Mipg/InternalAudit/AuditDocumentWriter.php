<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Enums\Mipg\InternalAudit\AuditStatus;
use App\Office\Exceptions\Mipg\InternalAudit\InternalAuditException;
use App\Office\Models\Mipg\InternalAudit\AuditTest;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use Illuminate\Http\UploadedFile;

/**
 * Keeps the documents of the audit itself, such as the minutes of its
 * meetings, and removes the ones its team attached.
 */
class AuditDocumentWriter
{
    private const array STEPS = [AuditStatus::Planning, AuditStatus::Execution, AuditStatus::Communication];

    public function __construct(private AuditLock $lock, private InternalAuditFiles $files) {}

    /**
     * @param  list<UploadedFile>  $uploads
     *
     * @throws InternalAuditException
     */
    public function attach(InternalAudit $audit, array $uploads): void
    {
        $this->lock->team($audit, self::STEPS, fn () => null);
        $this->files->storing($uploads, fn (array $stored) => $this->lock->team($audit, self::STEPS, fn (InternalAudit $audit) => $this->files->keep($audit, $stored)));
    }

    /**
     * What who is audited handed over is not removed, nor the evidence of a
     * finished test.
     *
     * @throws InternalAuditException
     */
    public function delete(InternalAudit $audit, string $documentId): void
    {
        $this->lock->team($audit, self::STEPS, function (InternalAudit $audit) use ($documentId): void {
            $document = InternalAuditFiles::of($audit, $documentId);
            $subject = $document->subject;

            if (! ($subject instanceof InternalAudit || ($subject instanceof AuditTest && $audit->status === AuditStatus::Execution && $audit->tests()->lockForUpdate()->findOrFail($subject->id)->finished_at === null))) {
                throw new InternalAuditException('document.kept');
            }

            $this->files->remove($document);
        });
    }
}

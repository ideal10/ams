<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Models\Mipg\InternalAudit\AuditDocument;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use App\Office\Services\Mipg\DocumentManagement\ArchiveStorage;
use App\Office\Services\Mipg\DocumentManagement\StoredDocument;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * The files of the module. They are stored before the write that keeps them,
 * and removed if it fails.
 */
class InternalAuditFiles
{
    private const string ROOT = 'internal-audit';

    public function __construct(private ArchiveStorage $storage, private InternalAuditAccess $access) {}

    /**
     * @return array<string, list<string>> of the field `files`
     */
    public static function rules(): array
    {
        return ['files' => ['nullable', 'array', 'list', 'max:'.ArchiveStorage::maxUploads()], 'files.*' => ['file']];
    }

    /**
     * Stores the files and runs the write that keeps them.
     *
     * @template T
     *
     * @param  list<UploadedFile>  $uploads
     * @param  Closure(list<StoredDocument>): T  $write
     * @return T
     *
     * @throws Throwable
     */
    public function storing(array $uploads, Closure $write): mixed
    {
        $stored = [];

        try {
            foreach ($uploads as $upload) {
                $stored[] = $this->storage->put(self::ROOT, $upload);
            }

            return $write($stored);
        } catch (Throwable $e) {
            $this->storage->delete(array_column($stored, 'path'));

            throw $e;
        }
    }

    /**
     * Keeps stored files of what they belong to, inside its transaction.
     *
     * @param  list<StoredDocument>  $stored
     */
    public function keep(Model $subject, array $stored): void
    {
        foreach ($stored as $file) {
            AuditDocument::create([
                'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(), 'path' => $file->path, 'original_name' => $file->name, 'mime_type' => $file->mimeType, 'size' => $file->size,
                'sha256' => $file->sha256, 'uploaded_by' => $this->access->userId,
            ]);
        }
    }

    /** Deletes a document inside a transaction; the file goes when it ends. */
    public function remove(AuditDocument $document): void
    {
        $document->delete();
        DB::afterCommit(fn (): array => $this->storage->delete([$document->path]));
    }

    public function serve(AuditDocument $document, bool $asAttachment): StreamedResponse
    {
        return $this->storage->serve($document->stored(), $asAttachment);
    }

    /** A document of the audit, of its tests or of its requests. */
    public static function of(InternalAudit $audit, string $documentId): AuditDocument
    {
        $document = AuditDocument::query()->with('subject')->findOrFail($documentId);
        $auditId = $document->subject instanceof InternalAudit ? $document->subject->id : $document->subject?->getAttribute('internal_audit_id');
        abort_unless($auditId === $audit->id, 404);

        return $document;
    }

    /**
     * @return array{id: string, name: string, size: int, is_viewable: bool, uploaded_by: string, uploaded_at: string|null}
     */
    public static function row(AuditDocument $document): array
    {
        return [
            'id' => $document->id, 'name' => $document->original_name, 'size' => $document->size, 'is_viewable' => ArchiveStorage::isViewable($document->mime_type),
            'uploaded_by' => $document->uploader->name, 'uploaded_at' => ArchiveClock::moment($document->created_at),
        ];
    }
}

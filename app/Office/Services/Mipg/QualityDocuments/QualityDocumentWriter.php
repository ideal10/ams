<?php

namespace App\Office\Services\Mipg\QualityDocuments;

use App\Exceptions\TranslatableException;
use App\Office\Enums\Mipg\QualityDocuments\QualityDocumentStatus;
use App\Office\Exceptions\Mipg\QualityDocuments\QualityDocumentException;
use App\Office\Models\Mipg\Processes\QualityProcess;
use App\Office\Models\Mipg\QualityDocuments\QualityDocument;
use App\Office\Models\Mipg\QualityDocuments\QualityDocumentSetting;
use App\Office\Models\Mipg\QualityDocuments\QualityDocumentType;
use App\Office\Models\Mipg\QualityDocuments\QualityDocumentVersion;
use App\Office\Models\Mipg\QualityDocuments\QualityPolicy;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use App\Office\Services\Mipg\DocumentManagement\ArchiveStorage;
use App\Office\Services\Mipg\DocumentManagement\StoredDocument;
use App\Office\Services\Mipg\OrganizationNames;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Writes the quality documents. A document is never deleted, it is repealed,
 * and a new version keeps the ones before it.
 *
 * @phpstan-type Version array{version: string, approved_on: string, responsible: string, is_change: bool, changes: string}
 */
class QualityDocumentWriter
{
    public const string FOLDER = 'quality-documents';

    public function __construct(private ArchiveStorage $storage, private OrganizationNames $names) {}

    /**
     * @param  array{process: int, type: int, policy: int|null, title: string, alternate_code: string}  $data
     * @param  Version  $version
     *
     * @throws TranslatableException
     */
    public function create(array $data, array $version, UploadedFile $upload, string $userId): QualityDocument
    {
        return $this->storing($upload, function (StoredDocument $file) use ($data, $version, $userId): QualityDocument {
            $entity = (string) QualityDocumentSetting::query()->value('entity_code');
            // Locked, so two documents of the process never get the same number.
            $process = QualityProcess::query()->where('number', $data['process'])->lockForUpdate()->firstOrFail();
            $type = QualityDocumentType::query()->where('number', $data['type'])->firstOrFail();

            match (true) {
                $entity === '' => throw new QualityDocumentException('without_entity_code'),
                ! $process->is_active => throw new QualityDocumentException('inactive_process'),
                ! $type->is_active => throw new QualityDocumentException('inactive_type'),
                default => null,
            };

            $sequence = (int) QualityDocument::query()->where('quality_process_id', $process->id)->where('quality_document_type_id', $type->id)->max('sequence');

            // A process that took the prefix of another may find its codes used.
            do {
                $sequence++;
                $code = sprintf('%s-%s-%s-%03d', $process->prefix, $entity, $type->prefix, $sequence);
            } while (QualityDocument::query()->where('code', $code)->exists());

            $document = QualityDocument::create([
                'code' => $code, 'sequence' => $sequence, 'quality_process_id' => $process->id, 'quality_document_type_id' => $type->id, 'quality_policy_id' => self::policy($type, $data['policy']),
                'title' => $data['title'], 'alternate_code' => $data['alternate_code'],
            ]);
            $this->keepVersion($document, 1, $version, $file, $userId);

            return $document;
        });
    }

    /**
     * Corrects the document and its latest version. Its file only changes
     * when another is given.
     *
     * @param  array{process: int|null, policy: int|null, title: string, alternate_code: string}  $data  `process` only counts for one without process
     * @param  Version  $version
     *
     * @throws TranslatableException
     */
    public function correct(QualityDocument $document, array $data, array $version, ?UploadedFile $upload): void
    {
        $replaced = null;

        $this->storing($upload, function (?StoredDocument $file) use ($document, $data, $version, &$replaced): void {
            $document = $this->locked($document);
            self::assertNotRepealed($document);
            [$latest, $previous] = [$document->versions->first(), $document->versions->get(1)];

            if ($previous !== null && ! VersionNumber::isGreater($version['version'], $previous->version)) {
                throw new QualityDocumentException('version_not_lower', ['version' => $previous->version]);
            }

            if ($data['process'] !== null && $data['process'] !== $document->process?->number) {
                if ($document->process !== null) {
                    throw new QualityDocumentException('process_fixed');
                }

                $document->quality_process_id = QualityProcess::query()->where('number', $data['process'])->firstOrFail()->id;
            }

            $document->fill(['title' => $data['title'], 'alternate_code' => $data['alternate_code'], 'quality_policy_id' => self::policy($document->type, $data['policy'])])->save();
            $replaced = $file === null ? null : $latest->path;
            $latest->fill([...$this->versionColumns($version, $latest), ...($file === null ? [] : QualityDocumentVersion::fileColumns($file))])->save();
        });

        if ($replaced !== null) {
            $this->storage->delete([$replaced]);
        }
    }

    /**
     * Adds a version, with which the document applies again if it was being
     * improved.
     *
     * @param  Version  $version
     *
     * @throws TranslatableException
     */
    public function addVersion(QualityDocument $document, array $version, UploadedFile $upload, string $userId): void
    {
        $this->storing($upload, function (StoredDocument $file) use ($document, $version, $userId): void {
            $document = $this->locked($document);
            self::assertNotRepealed($document);
            $latest = $document->versions->first();

            if (! VersionNumber::isGreater($version['version'], $latest->version)) {
                throw new QualityDocumentException('version_not_greater', ['version' => $latest->version]);
            }

            $this->keepVersion($document, $latest->number + 1, $version, $file, $userId);

            if ($document->status !== QualityDocumentStatus::Current) {
                $document->update(['status' => QualityDocumentStatus::Current, 'status_on' => ArchiveClock::today(), 'status_reason' => '']);
            }
        });
    }

    /**
     * Says that the document is being improved, was repealed, or applies
     * again.
     *
     * @throws QualityDocumentException
     */
    public function changeStatus(QualityDocument $document, QualityDocumentStatus $status, string $reason = ''): void
    {
        DB::transaction(function () use ($document, $status, $reason): void {
            $document = $this->locked($document);

            if ($document->status === $status) {
                throw new QualityDocumentException('wrong_status', ['status' => mb_strtolower($status->label())]);
            }

            if ($status === QualityDocumentStatus::InImprovement) {
                self::assertNotRepealed($document);
            }

            $document->update(['status' => $status, 'status_on' => ArchiveClock::today(), 'status_reason' => $reason]);
        });
    }

    /**
     * @param  Version  $version
     */
    private function keepVersion(QualityDocument $document, int $number, array $version, StoredDocument $file, string $userId): void
    {
        QualityDocumentVersion::create(['quality_document_id' => $document->id, 'number' => $number, ...$this->versionColumns($version), ...QualityDocumentVersion::fileColumns($file), 'created_by' => $userId]);
    }

    /**
     * @param  Version  $version
     * @return array<string, mixed>
     */
    private function versionColumns(array $version, ?QualityDocumentVersion $current = null): array
    {
        if ($version['approved_on'] > ArchiveClock::today()) {
            throw new QualityDocumentException('future_day');
        }

        return [
            'version' => $version['version'], 'approved_on' => $version['approved_on'], 'is_change' => $version['is_change'], 'changes' => $version['changes'],
            'responsible_identification' => $version['responsible'], 'responsible_name' => $this->names->person($version['responsible'], $current->responsible_identification ?? '', $current->responsible_name ?? ''),
        ];
    }

    private static function policy(QualityDocumentType $type, ?int $policy): ?string
    {
        if (! $type->isPolicy()) {
            return null;
        }

        return $policy === null ? throw new QualityDocumentException('policy_required') : QualityPolicy::query()->where('number', $policy)->firstOrFail()->id;
    }

    private function locked(QualityDocument $document): QualityDocument
    {
        return QualityDocument::query()->with(['versions', 'type', 'process'])->lockForUpdate()->findOrFail($document->id);
    }

    private static function assertNotRepealed(QualityDocument $document): void
    {
        if ($document->status === QualityDocumentStatus::Repealed) {
            throw new QualityDocumentException('repealed');
        }
    }

    /**
     * Stores the file and runs the write that keeps it, in a transaction. If
     * it fails, the file goes.
     *
     * @template T
     *
     * @param  Closure(StoredDocument|null): T  $write
     * @return T
     */
    private function storing(?UploadedFile $upload, Closure $write): mixed
    {
        $file = $upload === null ? null : $this->storage->put(self::FOLDER, $upload);

        try {
            return DB::transaction(fn (): mixed => $write($file));
        } catch (Throwable $e) {
            $this->storage->delete($file === null ? [] : [$file->path]);

            throw $e;
        }
    }
}

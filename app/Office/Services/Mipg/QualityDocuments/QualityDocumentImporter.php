<?php

namespace App\Office\Services\Mipg\QualityDocuments;

use App\Office\Enums\Mipg\QualityDocuments\QualityDocumentStatus;
use App\Office\Exceptions\Mipg\QualityDocuments\QualityDocumentException;
use App\Office\Models\Mipg\Processes\QualityProcess;
use App\Office\Models\Mipg\QualityDocuments\QualityDocument;
use App\Office\Models\Mipg\QualityDocuments\QualityDocumentSetting;
use App\Office\Models\Mipg\QualityDocuments\QualityDocumentType;
use App\Office\Models\Mipg\QualityDocuments\QualityDocumentVersion;
use App\Office\Models\Mipg\QualityDocuments\QualityPolicy;
use App\Office\Services\Financiero\FinancieroQualityDocuments;
use App\Office\Services\Mipg\DocumentManagement\ArchiveStorage;
use App\Office\Services\Treasury\IcaTax\Import\IcaImportReport;
use Illuminate\Support\Facades\DB;

/**
 * Copies the quality documents of Financiero, which keeps its own. It can be
 * repeated: it only adds what is missing and never changes what is here.
 *
 * The files come afterwards, a few at a time (`files()`), so it can stop and
 * go on.
 *
 * @phpstan-import-type Document from FinancieroQualityDocuments
 */
class QualityDocumentImporter
{
    private const int FILES_AT_ONCE = 5;

    public function __construct(private FinancieroQualityDocuments $financiero, private ArchiveStorage $storage) {}

    /**
     * @return array{added: int}
     *
     * @throws QualityDocumentException
     */
    public function bring(): array
    {
        $found = $this->financiero->all();

        $added = DB::transaction(function () use ($found): int {
            if ($found['entity_code'] !== '') {
                (QualityDocumentSetting::query()->lockForUpdate()->first() ?? new QualityDocumentSetting)->fill(['entity_code' => $found['entity_code']])->save();
            }

            foreach ($found['types'] as $type) {
                QualityDocumentType::query()->firstOrCreate(['number' => $type['number']], ['name' => $type['name'], 'prefix' => $type['prefix'], 'is_active' => $type['is_active']]);
            }

            foreach ($found['policies'] as $policy) {
                QualityPolicy::query()->firstOrCreate(['number' => $policy['number']], ['name' => $policy['name'], 'is_active' => $policy['is_active']]);
            }

            $processes = QualityProcess::query()->pluck('id', 'number');
            $types = QualityDocumentType::query()->pluck('id', 'number');
            $policies = QualityPolicy::query()->pluck('id', 'number');
            $known = QualityDocument::query()->pluck('code')->flip();
            $added = 0;

            foreach ($found['documents'] as $row) {
                if (! $known->has($row['code']) && $types->has($row['type'])) {
                    $this->add($row, $processes->get($row['process']), $types[$row['type']], $policies->get($row['policy']));
                    $added++;
                }
            }

            // The ones whose process was brought after them.
            QualityDocument::query()->whereNull('quality_process_id')->whereIn('legacy_process', $processes->keys())->get()
                ->each(fn (QualityDocument $document) => $document->update(['quality_process_id' => $processes[$document->legacy_process]]));

            return $added;
        });

        return ['added' => $added];
    }

    /**
     * Reports what the entity will have to complete.
     */
    public function review(IcaImportReport $report): void
    {
        foreach (QualityDocument::query()->with('latestVersion')->orderBy('code')->get() as $document) {
            $version = $document->latestVersion;

            foreach (array_keys(array_filter([
                "Its process ({$document->legacy_process}) does not exist: assign one" => $document->quality_process_id === null,
                'Financiero lost its version, date and responsible' => $version?->version === '',
                'Financiero does not have its file' => $version?->path === null && $version?->legacy_file === null,
            ])) as $message) {
                $report->warn('documents', 'document', $document->code, $message);
            }
        }
    }

    /**
     * Copies some of the files that are still missing.
     *
     * @return int how many are left
     *
     * @throws QualityDocumentException
     */
    public function files(): int
    {
        $versions = QualityDocumentVersion::query()->whereNull('path')->whereNotNull('legacy_file')->orderBy('id')->limit(self::FILES_AT_ONCE)->get();

        foreach ($versions as $version) {
            $contents = $this->financiero->file((string) $version->legacy_file);

            if ($contents === null) {
                $version->update(['legacy_file' => null]);

                continue;
            }

            $file = $this->storage->putContents(QualityDocumentWriter::FOLDER, (string) $version->legacy_file, $contents);
            // Not if somebody gave it a file, or copied this one, meanwhile.
            $isKept = DB::transaction(function () use ($version, $file): bool {
                $current = QualityDocumentVersion::query()->lockForUpdate()->findOrFail($version->id);

                return $current->path === null && $current->update(QualityDocumentVersion::fileColumns($file));
            });

            if (! $isKept) {
                $this->storage->delete([$file->path]);
            }
        }

        return $this->pendingFiles();
    }

    public function pendingFiles(): int
    {
        return QualityDocumentVersion::query()->whereNull('path')->whereNotNull('legacy_file')->count();
    }

    /**
     * @param  Document  $row
     */
    private function add(array $row, ?string $process, string $type, ?string $policy): void
    {
        $status = match (true) {
            $row['is_repealed'] => QualityDocumentStatus::Repealed,
            $row['is_in_improvement'] => QualityDocumentStatus::InImprovement,
            default => QualityDocumentStatus::Current,
        };
        $document = QualityDocument::create([
            'code' => $row['code'], 'sequence' => $row['sequence'], 'quality_process_id' => $process, 'legacy_process' => $row['process'], 'quality_document_type_id' => $type, 'quality_policy_id' => $policy,
            'alternate_code' => $row['alternate_code'], 'title' => $row['title'], 'status' => $status, 'status_on' => $status === QualityDocumentStatus::InImprovement ? $row['improvement_on'] : null,
        ]);
        QualityDocumentVersion::create([
            'quality_document_id' => $document->id, 'number' => 1, 'version' => $row['version'], 'approved_on' => $row['approved_on'], 'is_change' => $row['is_change'], 'changes' => $row['changes'],
            'responsible_identification' => $row['responsible_identification'], 'responsible_name' => $row['responsible_name'], 'legacy_file' => $row['file'],
        ]);
    }
}

<?php

namespace App\Office\Services\Mipg\QualityDocuments;

use App\Office\Models\Mipg\Processes\QualityProcess;
use App\Office\Models\Mipg\QualityDocuments\QualityDocument;
use App\Office\Models\Mipg\QualityDocuments\QualityDocumentType;
use App\Office\Models\Mipg\QualityDocuments\QualityDocumentVersion;
use App\Office\Models\Mipg\QualityDocuments\QualityPolicy;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use App\Office\Services\Mipg\DocumentManagement\ArchiveStorage;
use App\Office\Services\Mipg\InternalAudit\AuditSheet;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Reads the quality documents for their screens and spreadsheets.
 */
class QualityDocumentCatalog
{
    /**
     * Every document with its latest version, by process and code; the ones
     * without process at the end.
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return QualityDocument::query()->with(['process', 'type', 'policy', 'latestVersion'])->get()
            ->sortBy(fn (QualityDocument $document): array => [$document->process->number ?? PHP_INT_MAX, $document->type->number, $document->sequence, $document->code])
            ->map(self::row(...))->values()->all();
    }

    /**
     * What the list shows with these filters, as its page applies them.
     *
     * @param  array{search: string, process: string, type: string, status: string}  $filters
     */
    public function spreadsheet(array $filters): Spreadsheet
    {
        $rows = array_filter($this->all(), fn (array $row): bool => ($filters['process'] === '' || (string) ($row['process_number'] ?? 'none') === $filters['process'])
            && ($filters['type'] === '' || (string) $row['type_number'] === $filters['type'])
            && ($filters['status'] === '' || $row['status'] === $filters['status'])
            && str_contains(self::plain("{$row['code']} {$row['alternate_code']} {$row['title']} {$row['process_name']} {$row['responsible_name']}"), self::plain($filters['search'])));

        $spreadsheet = new Spreadsheet;
        AuditSheet::fill($spreadsheet->getActiveSheet()->setTitle('Documentos'), 'Listado maestro de documentos de calidad', '', [
            ['Código', 20], ['Código alterno', 16], ['Título', 55], ['Proceso', 38], ['Tipo', 22], ['Política', 30], ['Versión', 9], ['Aprobado', 12], ['Responsable', 30], ['Estado', 12], ['Desde', 12], ['Archivo', 28],
        ], array_values(array_map(fn (array $row): array => [
            $row['code'], $row['alternate_code'], $row['title'], $row['process_name'], $row['type_name'], $row['policy_name'], $row['version'], AuditSheet::day($row['approved_on']), $row['responsible_name'], $row['status_label'], AuditSheet::day($row['status_on']), $row['file_name'],
        ], $rows)), [7, 10]);

        return $spreadsheet;
    }

    /**
     * The document with its versions, the latest first.
     *
     * @return array<string, mixed>
     */
    public function detail(QualityDocument $document): array
    {
        $document->load(['process', 'type', 'policy', 'latestVersion', 'versions.creator']);

        return [
            ...self::row($document),
            'legacy_process' => $document->legacy_process,
            'is_policy' => $document->type->isPolicy(),
            'policy_number' => $document->policy?->number,
            'next_version' => VersionNumber::next($document->latestVersion->version ?? ''),
            'versions' => $document->versions->map(fn (QualityDocumentVersion $version): array => [
                ...self::version($version), 'changes' => (string) $version->changes, 'size' => $version->size, 'created_by' => $version->creator->name ?? '', 'created_at' => ArchiveClock::moment($version->created_at),
            ])->all(),
        ];
    }

    /**
     * @return array{previous: string|null, next: string|null} the codes beside it
     */
    public function neighbors(QualityDocument $document): array
    {
        return [
            'previous' => QualityDocument::query()->where('code', '<', $document->code)->max('code'),
            'next' => QualityDocument::query()->where('code', '>', $document->code)->min('code'),
        ];
    }

    /**
     * The versions approved in a year, the latest first.
     *
     * @return list<array<string, mixed>>
     */
    public function changes(int $year): array
    {
        return QualityDocumentVersion::query()->with(['document.process', 'document.type'])->whereYear('approved_on', $year)->orderByDesc('approved_on')->orderByDesc('id')->get()
            ->map(fn (QualityDocumentVersion $version): array => [
                'id' => $version->id, 'code' => $version->document->code, 'title' => $version->document->title, 'process_number' => $version->document->process?->number, 'process_name' => $version->document->process->name ?? '',
                'type_name' => $version->document->type->name, 'status' => $version->document->status->value, 'status_label' => $version->document->status->label(), ...self::version($version), 'changes' => (string) $version->changes,
            ])->all();
    }

    public function changesSpreadsheet(int $year): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        AuditSheet::fill($spreadsheet->getActiveSheet()->setTitle('Cambios'), 'Historial de cambios de los documentos de calidad', (string) $year, [
            ['Aprobado', 12], ['Código', 20], ['Título', 50], ['Proceso', 38], ['Tipo', 22], ['Versión', 9], ['Mejora o cambio', 12], ['Descripción', 60], ['Responsable', 30],
        ], array_map(fn (array $row): array => [
            AuditSheet::day($row['approved_on']), $row['code'], $row['title'], $row['process_name'], $row['type_name'], $row['version'], $row['is_change'] ? 'Sí' : 'No', $row['changes'], $row['responsible_name'],
        ], $this->changes($year)), [0]);

        return $spreadsheet;
    }

    /**
     * @return list<int> the years with an approved version, and the current one, the latest first
     */
    public function years(): array
    {
        return QualityDocumentVersion::query()->whereNotNull('approved_on')->selectRaw('distinct year(approved_on) as year')->pluck('year')
            ->map(fn (mixed $year): int => (int) $year)->push(ArchiveClock::now()->year)->unique()->sortDesc()->values()->all();
    }

    /**
     * What a form picks from.
     *
     * @return array{processes: list<array<string, mixed>>, types: list<array<string, mixed>>, policies: list<array<string, mixed>>}
     */
    public function options(): array
    {
        return [
            'processes' => QualityProcess::query()->orderBy('number')->get()->map(fn (QualityProcess $process): array => $process->only(['number', 'name', 'prefix', 'is_active']))->all(),
            'types' => QualityDocumentType::query()->orderBy('number')->get()->map(fn (QualityDocumentType $type): array => [...$type->only(['number', 'name', 'prefix', 'is_active']), 'is_policy' => $type->isPolicy()])->all(),
            'policies' => QualityPolicy::query()->orderBy('number')->get()->map(fn (QualityPolicy $policy): array => $policy->only(['number', 'name', 'is_active']))->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(QualityDocument $document): array
    {
        return [
            ...$document->only(['id', 'code', 'alternate_code', 'title', 'status_reason']),
            'process_number' => $document->process?->number, 'process_name' => $document->process->name ?? '', 'type_number' => $document->type->number, 'type_name' => $document->type->name, 'policy_name' => $document->policy->name ?? '',
            'status' => $document->status->value, 'status_label' => $document->status->label(), 'status_on' => $document->status_on?->toDateString(),
            ...self::version($document->latestVersion ?? new QualityDocumentVersion),
            'id' => $document->id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function version(QualityDocumentVersion $version): array
    {
        return [
            'id' => $version->id, 'number' => $version->number, 'version' => $version->version, 'approved_on' => $version->approved_on?->toDateString(), 'is_change' => $version->is_change,
            'responsible_identification' => $version->responsible_identification, 'responsible_name' => $version->responsible_name,
            'has_file' => $version->path !== null, 'is_file_pending' => $version->path === null && $version->legacy_file !== null, 'is_viewable' => ArchiveStorage::isViewable($version->mime_type), 'file_name' => $version->original_name,
        ];
    }

    private static function plain(string $text): string
    {
        return Str::lower(Str::ascii(trim($text)));
    }
}

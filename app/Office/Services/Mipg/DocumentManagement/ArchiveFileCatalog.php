<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\ArchiveFileStatus;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveLoanStatus;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveSupport;
use App\Office\Models\Mipg\DocumentManagement\ArchiveDocument;
use App\Office\Models\Mipg\DocumentManagement\ArchiveFile;
use App\Office\Models\Mipg\DocumentManagement\ArchiveFileGrant;
use App\Office\Models\Mipg\DocumentManagement\RetentionSchedule;
use App\Office\Models\Mipg\DocumentManagement\RetentionSeries;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The files the user of `ArchiveAccess` sees, as the screens and the prints
 * show them.
 */
final readonly class ArchiveFileCatalog
{
    public const int PER_PAGE = 50;

    public function __construct(private ArchiveAccess $access, private ArchiveLocationTree $locations) {}

    /**
     * The files the user sees, with their totals.
     *
     * @return Builder<ArchiveFile>
     */
    public function query(): Builder
    {
        return $this->access->scope(ArchiveFile::query()->withTotals());
    }

    /**
     * One page of files, the newest first.
     *
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public function search(ArchiveFileSearch $search, int $page): array
    {
        $files = $search->apply($this->query())->orderByDesc('year')->orderByDesc('sequence')->paginate(self::PER_PAGE, page: max(1, $page));

        return ['rows' => $this->rows($files->getCollection()), 'total' => $files->total(), 'page' => $files->currentPage(), 'pages' => $files->lastPage()];
    }

    /**
     * The file with its totals; a 404 when it does not exist or the user may
     * not see it.
     */
    public function find(string $number): ArchiveFile
    {
        return $this->query()->where('number', $number)->firstOrFail();
    }

    /**
     * The dependencies of the files the user sees, for the filters.
     *
     * @return list<array{code: int, name: string}>
     */
    public function dependencies(): array
    {
        return $this->access->scope(ArchiveFile::query())->groupBy('dependency_code')->orderByRaw('max(dependency_name)')
            ->selectRaw('dependency_code, max(dependency_name) as dependency_name')->get()
            ->map(fn (ArchiveFile $file): array => ['code' => $file->dependency_code, 'name' => $file->dependency_name])->all();
    }

    /**
     * @param  iterable<ArchiveFile>  $files  of `query()`
     * @return list<array<string, mixed>>
     */
    public function rows(iterable $files): array
    {
        return collect($files)->map($this->row(...))->values()->all();
    }

    /**
     * @param  ArchiveFile  $file  of `query()`
     * @return array<string, mixed>
     */
    public function row(ArchiveFile $file): array
    {
        return [
            ...$file->only([
                'id', 'number', 'series_code', 'series_name', 'dependency_code', 'dependency_name', 'subject', 'party_identification', 'folder', 'notes',
                'management_years', 'central_years', 'documents_count', 'electronic_count', 'first_date', 'last_date',
            ]),
            'party_name' => $file->party_name ?: $file->party_identification,
            'support' => $file->support->value,
            'support_label' => $file->support->label(),
            'access_level' => $file->access_level->value,
            'access_label' => $file->access_level->label(),
            'location' => $this->locations->path($file->location_id),
            'box' => $this->locations->box($file->location_id),
            'opened_on' => $file->opened_on->toDateString(),
            'closed_on' => $file->closed_on?->toDateString(),
            'folios' => (int) $file->folios,
            'size' => (int) $file->size,
            'status' => $file->status->value,
            'status_label' => $file->status->label(),
            'stage' => $file->stage->value,
            'stage_label' => $file->stage->label(),
            'disposition' => $file->disposition?->value,
            'disposition_label' => $file->disposition?->label() ?? '',
            'management_until' => $file->management_until?->toDateString(),
            'central_until' => $file->central_until?->toDateString(),
        ];
    }

    /**
     * The file with its documents and who else reads it.
     *
     * @param  ArchiveFile  $file  of `find()`
     * @return array<string, mixed>
     */
    public function detail(ArchiveFile $file): array
    {
        $file->loadMissing(['documents.registrar', 'grants.granter', 'creator']);
        $loan = $file->loans()->where('status', ArchiveLoanStatus::Delivered)->first();

        return [
            ...$this->row($file),
            'series_id' => $file->retention_series_id,
            'access_reason' => $file->access_reason,
            'location_id' => $file->location_id,
            'index_hash' => $file->index_hash,
            'lent_to' => $loan === null ? '' : "{$loan->borrower_name} (hasta el {$loan->due_on->toDateString()})",
            'created_by' => $file->creator->name,
            'revision' => $file->revision,
            'can_manage' => $this->access->manages($file),
            'can_read' => $this->access->reads($file) && $file->status !== ArchiveFileStatus::Eliminated,
            'documents' => self::documents($file->documents),
            'grants' => $file->grants->map(fn (ArchiveFileGrant $grant): array => [
                'identification_number' => $grant->identification_number, 'name' => $grant->name,
                'granted_by' => $grant->granter->name, 'granted_at' => ArchiveClock::moment($grant->created_at),
            ])->all(),
        ];
    }

    /**
     * The places with files, and how many each one has.
     *
     * @return list<array<string, mixed>>
     */
    public function occupiedPlaces(): array
    {
        $totals = $this->access->scope(ArchiveFile::query()->existing())->whereNotNull('location_id')->groupBy('location_id')->toBase()
            ->selectRaw('location_id, count(*) as files, min(opened_on) as first_date, max(coalesce(closed_on, opened_on)) as last_date')->get()->keyBy('location_id');

        return array_values(array_map(fn (array $place): array => [
            ...array_intersect_key($place, array_flip(['id', 'number', 'archive_label', 'kind_label', 'path'])),
            'files' => (int) $totals[$place['id']]->files, 'first_date' => $totals[$place['id']]->first_date, 'last_date' => $totals[$place['id']]->last_date,
        ], array_filter($this->locations->all(), fn (array $place): bool => $totals->has($place['id']))));
    }

    /** How many files with paper have no place yet. */
    public function withoutPlace(): int
    {
        return $this->access->scope(ArchiveFile::query()->existing())->whereNull('location_id')->where('support', '!=', ArchiveSupport::Electronic)->count();
    }

    /**
     * The files kept in a place, by folder.
     *
     * @return list<array<string, mixed>>
     */
    public function keptIn(string $locationId): array
    {
        return $this->rows($this->query()->existing()->where('location_id', $locationId)->orderByRaw('cast(folder as unsigned), folder')->orderBy('year')->orderBy('sequence')->get());
    }

    /**
     * The series a file may be opened in: those of the table in force, of the
     * user's dependencies.
     *
     * @return Collection<string, RetentionSeries> by id
     */
    public function openingSeries(): Collection
    {
        return $this->seriesOf(RetentionSchedule::query()->inForceOn(ArchiveClock::today())->first())
            ->filter(fn (RetentionSeries $series): bool => $this->access->worksFor($series->dependency_code));
    }

    /**
     * The series a file may be closed in: those of the table in force on the
     * closing day (Acuerdo AGN 001 de 2024, art. 4.4.3), and the one that
     * matches its own. Paper closed before the first table was in force takes
     * the table the file was opened with.
     *
     * @param  string  $day  Y-m-d
     * @return array{series: Collection<string, RetentionSeries>, suggested: string|null, is_own_schedule: bool}
     */
    public function closingSeries(ArchiveFile $file, string $day): array
    {
        $own = $file->series;
        $schedule = RetentionSchedule::query()->inForceOn($day)->first() ?? $own->schedule;
        $series = $this->seriesOf($schedule);

        return [
            'series' => $series,
            'suggested' => $series->first(fn (RetentionSeries $candidate): bool => $candidate->id === $own->id
                || ($candidate->only(['dependency_code', 'series_code', 'subseries_code']) === $own->only(['dependency_code', 'series_code', 'subseries_code'])))?->id,
            'is_own_schedule' => $schedule->id === $own->retention_schedule_id,
        ];
    }

    /**
     * @param  Collection<string, RetentionSeries>  $series
     * @return list<array<string, mixed>>
     */
    public static function seriesOptions(Collection $series): array
    {
        return $series->map(fn (RetentionSeries $option): array => [
            ...$option->only(['id', 'dependency_code', 'dependency_name', 'management_years', 'central_years']),
            'code' => $option->fullCode(), 'name' => $option->fullName(), 'disposition' => $option->disposition->value, 'document_types' => $option->documentTypes->pluck('name')->all(),
        ])->values()->all();
    }

    /**
     * @return Collection<string, RetentionSeries>
     */
    private function seriesOf(?RetentionSchedule $schedule): Collection
    {
        return $schedule === null ? collect() : $schedule->series()->with('documentTypes')->get()->keyBy('id')->toBase();
    }

    /**
     * The documents in order. The paper ones carry their folios, counted from
     * the first; one that was withdrawn has none.
     *
     * @param  iterable<ArchiveDocument>  $documents
     * @return list<array<string, mixed>>
     */
    private static function documents(iterable $documents): array
    {
        $rows = [];
        $last = 0;

        foreach ($documents as $document) {
            $folios = $document->isWithdrawn() ? 0 : $document->folios;
            $rows[] = [
                ...$document->only(['id', 'position', 'type', 'name', 'original_name', 'mime_type', 'size', 'sha256', 'withdrawn_reason', 'folios']),
                'date' => $document->date->toDateString(),
                'support' => $document->support->value,
                'folio_range' => match (true) {
                    $folios === 0 => '',
                    $folios === 1 => (string) ($last + 1),
                    default => ($last + 1).'-'.($last + $folios),
                },
                'is_viewable' => ArchiveStorage::isViewable($document->mime_type),
                'registered_by' => $document->registrar->name,
                'registered_at' => ArchiveClock::moment($document->created_at),
            ];
            $last += $folios;
        }

        return $rows;
    }
}

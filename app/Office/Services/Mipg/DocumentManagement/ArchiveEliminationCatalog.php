<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\ArchiveEliminationStatus;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveFileStatus;
use App\Office\Enums\Mipg\DocumentManagement\FinalDisposition;
use App\Office\Enums\Mipg\DocumentManagement\RetentionAlert;
use App\Office\Models\Mipg\DocumentManagement\ArchiveDocument;
use App\Office\Models\Mipg\DocumentManagement\ArchiveElimination;
use App\Office\Models\Mipg\DocumentManagement\ArchiveEliminationItem;
use App\Office\Models\Mipg\DocumentManagement\ArchiveEliminationObservation;
use App\Office\Models\Mipg\DocumentManagement\ArchiveFile;
use App\Office\Models\Mipg\DocumentManagement\RetentionSchedule;
use Illuminate\Database\Eloquent\Builder;

/**
 * The eliminations of files, which are public, and the files that may enter
 * one.
 */
final readonly class ArchiveEliminationCatalog
{
    private const int PER_PAGE = 50;

    public function __construct(private ArchiveFileCatalog $files) {}

    /**
     * One page of eliminations, the ones in progress first.
     *
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public function search(?ArchiveEliminationStatus $status, int $page): array
    {
        $eliminations = $this->query()
            ->when($status, fn (Builder $found): Builder => $found->where('status', $status))
            ->orderByRaw("status in ('proposed', 'published', 'approved') desc")->orderByDesc('year')->orderByDesc('sequence')->paginate(self::PER_PAGE, page: max(1, $page));

        return ['rows' => $eliminations->getCollection()->map(self::row(...))->values()->all(), 'total' => $eliminations->total(), 'page' => $eliminations->currentPage(), 'pages' => $eliminations->lastPage()];
    }

    public function find(string $number): ArchiveElimination
    {
        return $this->query()->where('number', $number)->firstOrFail();
    }

    /**
     * The elimination with its files, in the place they had when it was
     * proposed, the observations and the tables that allow it. In `hidden`,
     * how many files the user does not see.
     *
     * @param  ArchiveElimination  $elimination  of `find()`
     * @return array<string, mixed>
     */
    public function detail(ArchiveElimination $elimination): array
    {
        $items = $elimination->items->keyBy('archive_file_id');
        $files = DocumentInventory::ordered($this->files->query()->whereIn('archive_files.id', $items->keys()))->get();

        return [
            ...self::row($elimination),
            'files' => $files->map(function (ArchiveFile $file) use ($items): array {
                /** @var ArchiveEliminationItem $item */
                $item = $items[$file->id];

                return [...$this->files->row($file), ...$item->only(['box', 'folder', 'excluded_reason'])];
            })->all(),
            'hidden' => $items->count() - $files->count(),
            'observations' => $elimination->observations->map(fn (ArchiveEliminationObservation $observation): array => [
                ...$observation->only(['id', 'person', 'text', 'answer']), 'date' => $observation->date->toDateString(),
            ])->all(),
            'schedules' => RetentionSchedule::query()->whereHas('series', fn (Builder $series): Builder => $series->whereIn('id', ArchiveFile::query()->whereIn('id', $items->keys())->select('retention_series_id')))
                ->orderBy('number')->get()->map(fn (RetentionSchedule $schedule): array => [
                    'name' => $schedule->name, 'approval' => (string) $schedule->approval_act,
                    'validation' => trim("{$schedule->validation_act} {$schedule->validation_date?->toDateString()}"), 'registry_number' => (string) $schedule->registry_number,
                ])->all(),
            'pending_deletion' => $this->pendingDeletion($elimination)->count(),
        ];
    }

    /**
     * The electronic documents of an executed elimination that are still in
     * the disk, also the withdrawn ones.
     *
     * @return Builder<ArchiveDocument>
     */
    public function pendingDeletion(ArchiveElimination $elimination): Builder
    {
        return ArchiveDocument::query()->where('path', '!=', '')->whereHas('file', fn (Builder $file): Builder => $file->where('status', ArchiveFileStatus::Eliminated)
            ->whereHas('eliminationItems', fn (Builder $items): Builder => $items->where('archive_elimination_id', $elimination->id)->where('excluded_reason', '')
                ->whereHas('elimination', fn (Builder $executed): Builder => $executed->where('status', ArchiveEliminationStatus::Executed))));
    }

    /**
     * The files whose retention is over and whose series is eliminated or
     * selected, in no other process.
     *
     * @return Builder<ArchiveFile>
     */
    public function candidates(): Builder
    {
        return DocumentInventory::ordered(RetentionAlert::Dispose->apply($this->files->query(), ArchiveClock::today())->where('disposition', '!=', FinalDisposition::Conservation)->idle()->with('series.schedule'));
    }

    /**
     * The candidates to choose from. `registry_number` is '' when the table
     * of the file is not registered, and then it cannot be proposed.
     *
     * @return list<array<string, mixed>>
     */
    public function candidateRows(): array
    {
        return $this->candidates()->get()->map(fn (ArchiveFile $file): array => [...$this->files->row($file), 'registry_number' => (string) $file->series->schedule->registry_number])->all();
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(ArchiveElimination $elimination): array
    {
        return [
            ...$elimination->only(['id', 'number', 'reason', 'published_at_place', 'record_number', 'method', 'annulment_reason', 'files_count']),
            'status' => $elimination->status->value,
            'status_label' => $elimination->status->label(),
            'published_from' => $elimination->published_from?->toDateString(),
            'published_until' => $elimination->published_until?->toDateString(),
            'record_date' => $elimination->record_date?->toDateString(),
            'proposed_by' => $elimination->proposer->name,
            'proposed_at' => ArchiveClock::moment($elimination->created_at),
            'finished_by' => $elimination->finisher->name ?? '',
            'finished_at' => ArchiveClock::moment($elimination->finished_at),
        ];
    }

    /**
     * @return Builder<ArchiveElimination>
     */
    private function query(): Builder
    {
        return ArchiveElimination::query()->with(['proposer', 'finisher'])->withCount(['items as files_count' => fn (Builder $items): Builder => $items->where('excluded_reason', '')]);
    }
}

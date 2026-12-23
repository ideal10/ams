<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\ArchiveTransferStatus;
use App\Office\Enums\Mipg\DocumentManagement\TransferKind;
use App\Office\Models\Mipg\DocumentManagement\ArchiveFile;
use App\Office\Models\Mipg\DocumentManagement\ArchiveTransfer;
use App\Office\Models\Mipg\DocumentManagement\ArchiveTransferItem;
use Illuminate\Database\Eloquent\Builder;

/**
 * The transfers of the user's dependencies, or all of them for the keeper of
 * the archive, and the files waiting for one.
 */
final readonly class ArchiveTransferCatalog
{
    private const int PER_PAGE = 50;

    public function __construct(private ArchiveAccess $access, private ArchiveFileCatalog $files, private ArchiveLocationTree $locations) {}

    /**
     * One page of transfers, the ones to receive first.
     *
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public function search(?ArchiveTransferStatus $status, ?TransferKind $kind, int $page): array
    {
        $transfers = $this->query()
            ->when($status, fn (Builder $found): Builder => $found->where('status', $status))
            ->when($kind, fn (Builder $found): Builder => $found->where('kind', $kind))
            ->orderByRaw("status = 'sent' desc")->orderByDesc('year')->orderByDesc('sequence')->paginate(self::PER_PAGE, page: max(1, $page));

        return ['rows' => $transfers->getCollection()->map($this->row(...))->values()->all(), 'total' => $transfers->total(), 'page' => $transfers->currentPage(), 'pages' => $transfers->lastPage()];
    }

    /** A 404 when it does not exist or is of another dependency. */
    public function find(string $number): ArchiveTransfer
    {
        return $this->query()->where('number', $number)->firstOrFail();
    }

    /**
     * The transfer with its files, as they were received. In `hidden`, how
     * many of them are reserved and the user does not see.
     *
     * @param  ArchiveTransfer  $transfer  of `find()`
     * @return array<string, mixed>
     */
    public function detail(ArchiveTransfer $transfer): array
    {
        $items = $transfer->items->keyBy('archive_file_id');
        $files = $this->files->query()->whereIn('archive_files.id', $items->keys())->orderBy('series_code')->orderBy('year')->orderBy('sequence')->get();

        return [
            ...$this->row($transfer),
            'files' => $files->map(function (ArchiveFile $file) use ($items): array {
                /** @var ArchiveTransferItem $item */
                $item = $items[$file->id];

                return [
                    ...$this->files->row($file),
                    // It may have moved since then.
                    ...($item->is_accepted ? ['location' => $this->locations->path($item->location_id), 'box' => $this->locations->box($item->location_id), 'folder' => $item->folder] : []),
                    'is_accepted' => $item->is_accepted,
                    'reason' => $item->reason,
                ];
            })->all(),
            'hidden' => $items->count() - $files->count(),
        ];
    }

    /**
     * The files of a dependency the user may transfer today.
     *
     * @return Builder<ArchiveFile>
     */
    public function candidates(TransferKind $kind, int $dependency): Builder
    {
        return $kind->apply($this->files->query(), ArchiveClock::today())->where('dependency_code', $dependency)
            ->when(! $this->sends($kind, $dependency), fn (Builder $none): Builder => $none->whereRaw('false'))
            ->orderBy('series_code')->orderBy('year')->orderBy('sequence');
    }

    /**
     * The dependencies with files to transfer, and how many.
     *
     * @return list<array{code: int, name: string, files: int}>
     */
    public function waiting(TransferKind $kind): array
    {
        return $kind->apply($this->access->scope(ArchiveFile::query()), ArchiveClock::today())->toBase()
            ->groupBy('dependency_code')->selectRaw('dependency_code, max(dependency_name) as name, count(*) as files')->orderBy('name')->get()
            ->filter(fn (object $row): bool => $this->sends($kind, (int) $row->dependency_code))
            ->map(fn (object $row): array => ['code' => (int) $row->dependency_code, 'name' => $row->name, 'files' => (int) $row->files])->values()->all();
    }

    /** An office sends its own; only the keeper sends to the historical archive. */
    public function sends(TransferKind $kind, int $dependency): bool
    {
        return $this->access->isKeeper || ($kind === TransferKind::Primary && $this->access->worksFor($dependency));
    }

    /**
     * @return array<string, mixed>
     */
    private function row(ArchiveTransfer $transfer): array
    {
        return [
            ...$transfer->only(['id', 'number', 'dependency_name', 'notes', 'finishing_note', 'items_count', 'accepted_count']),
            'kind' => $transfer->kind->value,
            'kind_label' => $transfer->kind->label(),
            'status' => $transfer->status->value,
            'status_label' => $transfer->status->label(),
            'sent_by' => $transfer->sender->name,
            'sent_at' => ArchiveClock::moment($transfer->created_at),
            'finished_by' => $transfer->finisher->name ?? '',
            'finished_at' => ArchiveClock::moment($transfer->finished_at),
        ];
    }

    /**
     * @return Builder<ArchiveTransfer>
     */
    private function query(): Builder
    {
        return ArchiveTransfer::query()->with(['sender', 'finisher'])
            ->withCount(['items', 'items as accepted_count' => fn (Builder $items): Builder => $items->where('is_accepted', true)])
            ->when(! $this->access->isKeeper, fn (Builder $own): Builder => $own->whereIn('dependency_code', $this->access->dependencies));
    }
}

<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\ArchiveLoanStatus;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveSupport;
use App\Office\Models\Mipg\DocumentManagement\ArchiveFile;
use App\Office\Models\Mipg\DocumentManagement\ArchiveLoan;
use Illuminate\Database\Eloquent\Builder;

/**
 * The loans of the files the user sees, and the ones made to them.
 */
final readonly class ArchiveLoanCatalog
{
    private const int PER_PAGE = 50;

    /** How many files `lendable()` offers at a time. */
    private const int CHOICES = 20;

    public function __construct(private ArchiveAccess $access, private ArchiveFileCatalog $files) {}

    /**
     * One page of loans, the ones that wait for something first.
     *
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public function search(string $text, ?ArchiveLoanStatus $status, int $page): array
    {
        $like = '%'.addcslashes($text, '%_\\').'%';
        $loans = $this->query()
            ->when($text !== '', fn (Builder $found): Builder => $found->where(fn (Builder $any): Builder => $any
                ->whereAny(['number', 'borrower_identification', 'borrower_name'], 'like', $like)
                ->orWhereHas('file', fn (Builder $file): Builder => $file->whereAny(['subject', 'number'], 'like', $like))))
            ->when($status === ArchiveLoanStatus::Overdue, fn (Builder $found): Builder => $found->overdue())
            ->when($status !== null && $status !== ArchiveLoanStatus::Overdue, fn (Builder $found): Builder => $found->where('status', $status))
            ->orderByRaw("field(status, 'requested', 'delivered', 'returned', 'rejected')")->orderBy('due_on')->orderByDesc('id')
            ->paginate(self::PER_PAGE, page: max(1, $page));

        return ['rows' => $loans->getCollection()->map($this->row(...))->values()->all(), 'total' => $loans->total(), 'page' => $loans->currentPage(), 'pages' => $loans->lastPage()];
    }

    /** A 404 when it does not exist or the user may not see it. */
    public function find(string $number): ArchiveLoan
    {
        return $this->query()->where('number', $number)->firstOrFail();
    }

    /** How many files should be back already. */
    public function overdue(): int
    {
        return $this->query()->overdue()->count();
    }

    /**
     * The files with paper the user sees, the newest first, to choose which
     * one to ask for. One that is lent now may be asked for too: it waits.
     *
     * @return list<array{number: string, subject: string, series: string, lent_until: string|null}>
     */
    public function lendable(string $text): array
    {
        return (new ArchiveFileSearch($text))->apply($this->files->query())->existing()->where('support', '!=', ArchiveSupport::Electronic)
            ->withMax(['loans as lent_until' => fn (Builder $loans): Builder => $loans->where('status', ArchiveLoanStatus::Delivered)], 'due_on')
            ->orderByDesc('year')->orderByDesc('sequence')->limit(self::CHOICES)->get()
            ->map(fn (ArchiveFile $file): array => ['number' => $file->number, 'subject' => $file->subject, 'series' => "{$file->series_code} {$file->series_name}", 'lent_until' => $file->lent_until])->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function row(ArchiveLoan $loan): array
    {
        $status = $loan->currentStatus();

        return [
            ...$loan->only(['id', 'number', 'borrower_identification', 'borrower_name', 'reason', 'folios', 'note']),
            'file' => $loan->file->number,
            'subject' => $loan->file->subject,
            'series' => "{$loan->file->series_code} {$loan->file->series_name}",
            'dependency_name' => $loan->file->dependency_name,
            'due_on' => $loan->due_on->toDateString(),
            'status' => $status->value,
            'status_label' => $status->label(),
            'requested_by' => $loan->requester->name,
            'requested_at' => ArchiveClock::moment($loan->created_at),
            'delivered_by' => $loan->deliverer->name ?? '',
            'delivered_at' => ArchiveClock::moment($loan->delivered_at),
            'finished_by' => $loan->finisher->name ?? '',
            'finished_at' => ArchiveClock::moment($loan->finished_at),
            'can_attend' => $this->access->keeps($loan->file),
            'is_own' => $this->access->askedFor($loan),
        ];
    }

    /**
     * @return Builder<ArchiveLoan>
     */
    private function query(): Builder
    {
        return ArchiveLoan::query()->with(['file.grants', 'requester', 'deliverer', 'finisher'])->where(fn (Builder $seen): Builder => $seen
            ->where('requested_by', $this->access->userId)
            ->when($this->access->document !== '', fn (Builder $seen): Builder => $seen->orWhere('borrower_identification', $this->access->document))
            ->orWhereHas('file', fn (Builder $file): Builder => $this->access->scope($file)));
    }
}

<?php

namespace App\Admin\Services\PropertyHealth;

use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * A check defined by one query. The query must select `subject_id` (a string
 * that identifies the finding) and the evidence columns; a `subject_type`
 * column overrides the default when one query covers several tables.
 */
class SqlCheck implements PropertyCheck
{
    /**
     * @param  array{what: string, why: string, today: string, safe_to_ignore: string}  $explanation
     * @param  array<string, string>  $columns
     * @param  Closure(): Builder  $query
     */
    public function __construct(
        private readonly string $key,
        private readonly string $category,
        private readonly Severity $severity,
        private readonly string $title,
        private readonly array $explanation,
        private readonly array $columns,
        private readonly string $subjectType,
        private readonly Closure $query,
    ) {}

    public function key(): string
    {
        return $this->key;
    }

    public function category(): string
    {
        return $this->category;
    }

    public function severity(): Severity
    {
        return $this->severity;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function explanation(): array
    {
        return $this->explanation;
    }

    public function columns(): array
    {
        return $this->columns;
    }

    public function count(bool $dismissed = false): int
    {
        return $this->wrapped($dismissed)->count();
    }

    public function findings(int $page, int $perPage, bool $dismissed = false): LengthAwarePaginator
    {
        return $this->wrapped($dismissed)->orderBy('subject_id')
            ->paginate($perPage, ['*'], 'page', $page)
            ->through(fn (object $row) => $this->present($row));
    }

    public function find(string $subjectId): ?array
    {
        $row = $this->wrapped(null)->where('subject_id', $subjectId)->first();

        return $row === null ? null : $this->present($row);
    }

    /**
     * @return array{subject_type: string, subject_id: string, evidence: array<string, mixed>}
     */
    private function present(object $row): array
    {
        $row = (array) $row;
        $subjectType = $row['subject_type'] ?? $this->subjectType;
        $subjectId = (string) $row['subject_id'];
        unset($row['subject_id'], $row['subject_type']);

        return ['subject_type' => $subjectType, 'subject_id' => $subjectId, 'evidence' => RowCodec::forDisplay($row)];
    }

    /**
     * @param  bool|null  $dismissed  False for open findings, true for dismissed ones, null for both.
     */
    private function wrapped(?bool $dismissed): Builder
    {
        $query = DB::query()->fromSub(($this->query)(), 'finding');

        if ($dismissed === null) {
            return $query;
        }

        $isDismissed = fn (Builder $dismissals) => $dismissals->from('property_repair_dismissals as d')
            ->selectRaw('1')
            ->where('d.check_key', $this->key)
            ->whereColumn('d.subject_id', 'finding.subject_id');

        return $dismissed ? $query->whereExists($isDismissed) : $query->whereNotExists($isDismissed);
    }
}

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

    public function count(): int
    {
        return $this->wrapped()->count();
    }

    public function findings(int $page, int $perPage): LengthAwarePaginator
    {
        $paginator = $this->wrapped()->orderBy('subject_id')->paginate($perPage, ['*'], 'page', $page);

        return $paginator->through(function (object $row) {
            $row = (array) $row;
            $subjectType = $row['subject_type'] ?? $this->subjectType;
            $subjectId = (string) $row['subject_id'];
            unset($row['subject_id'], $row['subject_type']);

            return [
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'evidence' => RowCodec::forDisplay($row),
            ];
        });
    }

    private function wrapped(): Builder
    {
        return DB::query()->fromSub(($this->query)(), 'finding');
    }
}

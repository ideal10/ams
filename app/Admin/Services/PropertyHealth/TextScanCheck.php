<?php

namespace App\Admin\Services\PropertyHealth;

use Closure;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * A check that has to read text values in PHP, because SQL cannot tell valid
 * UTF-8 from damaged bytes or recognise mojibake reliably. It reads each row
 * once and keeps at most {@see self::CAP} findings.
 */
class TextScanCheck implements PropertyCheck
{
    public const CAP = 1000;

    private const VALUE_PREVIEW_LENGTH = 120;

    /** @var list<array{subject_type: string, subject_id: string, evidence: array<string, mixed>}>|null */
    private ?array $found = null;

    /**
     * @param  array{what: string, why: string, today: string, safe_to_ignore: string}  $explanation
     * @param  array<string, list<string>>  $columnsByTable  Table => text columns to read.
     * @param  Closure(string): ?string  $detect  Returns why a value is bad, or null when it is fine.
     */
    public function __construct(
        private readonly string $key,
        private readonly Severity $severity,
        private readonly string $title,
        private readonly array $explanation,
        private readonly array $columnsByTable,
        private readonly Closure $detect,
    ) {}

    public function key(): string
    {
        return $this->key;
    }

    public function category(): string
    {
        return 'text';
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
        return ['column' => 'Column', 'problem' => 'Problem', 'value' => 'Value (damaged bytes shown as �)'];
    }

    public function count(bool $dismissed = false): int
    {
        return count($this->visible($dismissed));
    }

    public function findings(int $page, int $perPage, bool $dismissed = false): LengthAwarePaginator
    {
        $all = $this->visible($dismissed);

        return new LengthAwarePaginator(
            array_slice($all, ($page - 1) * $perPage, $perPage),
            count($all),
            $perPage,
            $page,
            ['path' => LengthAwarePaginator::resolveCurrentPath(), 'pageName' => 'page'],
        );
    }

    public function find(string $subjectId): ?array
    {
        foreach ($this->scan() as $finding) {
            if ($finding['subject_id'] === $subjectId) {
                return $finding;
            }
        }

        return null;
    }

    /**
     * @return list<array{subject_type: string, subject_id: string, evidence: array<string, mixed>}>
     */
    private function visible(bool $dismissed): array
    {
        $dismissedIds = array_flip(DismissalStore::subjectIds($this->key));

        return array_values(array_filter(
            $this->scan(),
            fn (array $finding) => isset($dismissedIds[$finding['subject_id']]) === $dismissed,
        ));
    }

    /**
     * @return list<array{subject_type: string, subject_id: string, evidence: array<string, mixed>}>
     */
    private function scan(): array
    {
        if ($this->found !== null) {
            return $this->found;
        }

        $found = [];

        foreach ($this->columnsByTable as $table => $columns) {
            DB::table($table)->select(['id', ...$columns])->orderBy('id')->chunkById(500, function ($rows) use (&$found, $table, $columns) {
                foreach ($rows as $row) {
                    foreach ($columns as $column) {
                        $value = $row->{$column};
                        $problem = is_string($value) && $value !== '' ? ($this->detect)($value) : null;

                        if ($problem === null) {
                            continue;
                        }

                        $found[] = [
                            'subject_type' => $table,
                            'subject_id' => $row->id.':'.$column,
                            'evidence' => [
                                'column' => $column,
                                'problem' => $problem,
                                'value' => mb_substr(mb_scrub($value, 'UTF-8'), 0, self::VALUE_PREVIEW_LENGTH),
                            ],
                        ];

                        if (count($found) >= self::CAP) {
                            return false;
                        }
                    }
                }
            });

            if (count($found) >= self::CAP) {
                break;
            }
        }

        return $this->found = $found;
    }
}

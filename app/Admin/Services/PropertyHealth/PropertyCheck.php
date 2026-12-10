<?php

namespace App\Admin\Services\PropertyHealth;

use Illuminate\Pagination\LengthAwarePaginator;

/**
 * One read-only scan over the current tenant's property tables. Tenancy must
 * already be initialized. A check never writes.
 */
interface PropertyCheck
{
    /** Stable identifier used in URLs and dismissals, e.g. `owners.multiple-main`. */
    public function key(): string;

    /** One of `properties`, `records`, `owners`, `text`, `timestamps`, `integrity`. */
    public function category(): string;

    public function severity(): Severity;

    public function title(): string;

    /**
     * Plain-language help for the reviewer.
     *
     * @return array{what: string, why: string, today: string, safe_to_ignore: string}
     */
    public function explanation(): array;

    /**
     * Evidence columns shown for each finding, as column => label.
     *
     * @return array<string, string>
     */
    public function columns(): array;

    /**
     * Number of findings that are not dismissed (or only the dismissed ones).
     * A scan that has to read every row reports at most {@see TextScanCheck::CAP}.
     */
    public function count(bool $dismissed = false): int;

    /**
     * A page of findings that are not dismissed (or only the dismissed ones).
     * Each item is `subject_type`, `subject_id` and an `evidence` map that is
     * safe to send to the browser.
     */
    public function findings(int $page, int $perPage, bool $dismissed = false): LengthAwarePaginator;

    /**
     * One finding by its subject id, whether or not it is dismissed, or null
     * when the data no longer has that problem.
     *
     * @return array{subject_type: string, subject_id: string, evidence: array<string, mixed>}|null
     */
    public function find(string $subjectId): ?array;
}

<?php

namespace App\Admin\Services\PropertyHealth;

/**
 * One correction a reviewer can choose for a finding.
 *
 * An action only describes how to change data, always through the given
 * {@see RowWriter}. A preview is the same `apply()` executed inside a
 * transaction that is rolled back, so what the reviewer sees is exactly what
 * would be written.
 */
interface RepairAction
{
    /** Stable identifier stored with each run, e.g. `owners.set-main`. */
    public function key(): string;

    /**
     * @param  array<string, mixed>  $params  The reviewer's choices for this finding.
     * @return array<string, mixed> A short summary stored with the run.
     */
    public function apply(array $params, RowWriter $writer): array;
}

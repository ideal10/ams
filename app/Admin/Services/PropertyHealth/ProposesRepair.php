<?php

namespace App\Admin\Services\PropertyHealth;

/**
 * A repair a reviewer can pick for a finding, with the text and input fields
 * the review panel shows for it.
 */
interface ProposesRepair extends RepairAction
{
    /**
     * @return array{
     *     label: string,
     *     description: string,
     *     fields: list<array{name: string, label: string, type: 'select'|'text', required: bool, value?: string|null, suggestion?: string|null, help?: string, options?: list<array{value: string, label: string}>}>
     * }
     */
    public function proposal(string $subjectType, string $subjectId): array;
}

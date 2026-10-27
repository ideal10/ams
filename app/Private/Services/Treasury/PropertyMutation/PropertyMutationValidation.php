<?php

namespace App\Private\Services\Treasury\PropertyMutation;

use App\Private\Enums\Treasury\PropertyMutationIssueSeverity;

/**
 * The result of validating a property mutation: its issues, and for each line
 * the live record it would cancel (the fingerprint apply checks against).
 */
final readonly class PropertyMutationValidation
{
    /**
     * @param  list<PropertyMutationIssueData>  $issues
     * @param  array<string, array{record_id: string|null, updated_at: string|null}>  $fingerprints  Keyed by line id
     */
    public function __construct(
        public array $issues,
        public array $fingerprints,
    ) {}

    public function hasErrors(): bool
    {
        return $this->errors() !== [];
    }

    /**
     * @return list<PropertyMutationIssueData>
     */
    public function errors(): array
    {
        return $this->ofSeverity(PropertyMutationIssueSeverity::ERROR);
    }

    /**
     * @return list<PropertyMutationIssueData>
     */
    public function warnings(): array
    {
        return $this->ofSeverity(PropertyMutationIssueSeverity::WARNING);
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        $keys = array_map(fn (PropertyMutationIssueData $issue): string => $issue->key(), $this->issues);
        sort($keys);

        return $keys;
    }

    /**
     * @return list<PropertyMutationIssueData>
     */
    private function ofSeverity(PropertyMutationIssueSeverity $severity): array
    {
        return array_values(array_filter(
            $this->issues,
            fn (PropertyMutationIssueData $issue): bool => $issue->severity === $severity,
        ));
    }
}

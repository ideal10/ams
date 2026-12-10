<?php

namespace App\Admin\Services\PropertyHealth\Repairs;

use App\Admin\Services\PropertyHealth\ProposesRepair;
use App\Admin\Services\PropertyHealth\RowWriter;

/**
 * Numbers the live owners of a property year 1..n, keeping their current
 * relative order (ties broken by creation time).
 */
class RenumberOwnerOrder implements ProposesRepair
{
    public function key(): string
    {
        return 'owners.renumber-order';
    }

    public function proposal(string $subjectType, string $subjectId): array
    {
        return [
            'label' => 'Renumber the owners 1, 2, 3...',
            'description' => 'Keeps the current order of the owners of this year and gives each a distinct number.',
            'fields' => [],
        ];
    }

    public function apply(array $params, RowWriter $writer): array
    {
        [$propertyId, $year] = Subject::propertyYear((string) ($params['subject_id'] ?? ''));

        foreach (Subject::liveOwners($propertyId, $year) as $index => $owner) {
            if ((int) $owner['order'] !== $index + 1) {
                $writer->update('property_owners', $owner['id'], ['order' => $index + 1]);
            }
        }

        return ['property_id' => $propertyId, 'fiscal_year' => $year];
    }
}

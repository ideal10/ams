<?php

namespace App\Admin\Services\PropertyHealth\Repairs;

use App\Admin\Services\PropertyHealth\ProposesRepair;
use App\Admin\Services\PropertyHealth\RowWriter;

/**
 * Sets each live owner's stored total to the number of live owners that year.
 */
class RecountOwnerTotal implements ProposesRepair
{
    public function key(): string
    {
        return 'owners.recount-total';
    }

    public function proposal(string $subjectType, string $subjectId): array
    {
        return [
            'label' => 'Set the total to the owner count',
            'description' => 'Writes the number of live owners of this year into each owner\'s total.',
            'fields' => [],
        ];
    }

    public function apply(array $params, RowWriter $writer): array
    {
        [$propertyId, $year] = Subject::propertyYear((string) ($params['subject_id'] ?? ''));
        $owners = Subject::liveOwners($propertyId, $year);

        foreach ($owners as $owner) {
            if ($owner['total'] === null || (int) $owner['total'] !== count($owners)) {
                $writer->update('property_owners', $owner['id'], ['total' => count($owners)]);
            }
        }

        return ['property_id' => $propertyId, 'fiscal_year' => $year, 'total' => count($owners)];
    }
}

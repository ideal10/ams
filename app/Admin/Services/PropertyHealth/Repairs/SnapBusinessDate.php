<?php

namespace App\Admin\Services\PropertyHealth\Repairs;

use App\Admin\Services\PropertyHealth\ProposesRepair;
use App\Admin\Services\PropertyHealth\RowWriter;

/**
 * Puts an owner's created_at (an IGAC business date) back at 00:00:00,
 * keeping the calendar day it is stored on.
 */
class SnapBusinessDate implements ProposesRepair
{
    public function key(): string
    {
        return 'timestamps.snap-business-date';
    }

    public function proposal(string $subjectType, string $subjectId): array
    {
        return [
            'label' => 'Set the time to midnight',
            'description' => 'Keeps the stored calendar day and sets the time to 00:00:00. Check the day first: a value such as 19:00 may belong to the next day.',
            'fields' => [],
        ];
    }

    public function apply(array $params, RowWriter $writer): array
    {
        $id = (string) ($params['subject_id'] ?? '');

        if (($params['subject_type'] ?? null) !== 'property_owners') {
            throw Subject::invalid('subject_id', 'Only an owner\'s created_at is a business date.');
        }

        $current = TimestampColumns::row('property_owners', $id)['created_at'];
        $snapped = substr((string) $current, 0, 10).' 00:00:00';

        $writer->update('property_owners', $id, ['created_at' => $snapped]);

        return ['owner_id' => $id, 'created_at' => $snapped];
    }
}

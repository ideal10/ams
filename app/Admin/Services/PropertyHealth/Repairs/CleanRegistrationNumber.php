<?php

namespace App\Admin\Services\PropertyHealth\Repairs;

use App\Admin\Services\PropertyHealth\ProposesRepair;
use App\Admin\Services\PropertyHealth\RowWriter;
use Illuminate\Support\Facades\DB;

/**
 * Trims a registration number and turns an empty one into "none".
 */
class CleanRegistrationNumber implements ProposesRepair
{
    public function key(): string
    {
        return 'properties.clean-registration';
    }

    public function proposal(string $subjectType, string $subjectId): array
    {
        return [
            'label' => 'Trim it (empty becomes none)',
            'description' => 'Removes surrounding spaces from the registration number; an empty value is stored as no registration number.',
            'fields' => [],
        ];
    }

    public function apply(array $params, RowWriter $writer): array
    {
        $propertyId = (string) ($params['subject_id'] ?? '');
        $current = DB::table('properties')->where('id', $propertyId)->value('registration_number');
        $clean = $current === null || trim($current) === '' ? null : trim($current);

        if ($clean !== $current) {
            $writer->update('properties', $propertyId, ['registration_number' => $clean]);
        }

        return ['property_id' => $propertyId];
    }
}

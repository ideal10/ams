<?php

namespace App\Admin\Services\PropertyHealth\Repairs;

use App\Admin\Services\PropertyHealth\ProposesRepair;
use App\Admin\Services\PropertyHealth\RowWriter;
use Illuminate\Support\Facades\DB;

/**
 * Brings a soft-deleted property back. Only the property row changes: its
 * records and owners keep whatever deleted state they have.
 */
class RestoreProperty implements ProposesRepair
{
    public function key(): string
    {
        return 'properties.restore';
    }

    public function proposal(string $subjectType, string $subjectId): array
    {
        return [
            'label' => 'Restore the property',
            'description' => 'Clears the deleted date so the property is listed again. Its records and owners are not touched.',
            'fields' => [],
        ];
    }

    public function apply(array $params, RowWriter $writer): array
    {
        $propertyId = (string) ($params['subject_id'] ?? '');

        if (! DB::table('properties')->where('id', $propertyId)->whereNotNull('deleted_at')->exists()) {
            throw Subject::invalid('subject_id', 'This property is not deleted.');
        }

        $writer->update('properties', $propertyId, ['deleted_at' => null]);

        return ['property_id' => $propertyId];
    }
}

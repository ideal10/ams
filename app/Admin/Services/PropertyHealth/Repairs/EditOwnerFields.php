<?php

namespace App\Admin\Services\PropertyHealth\Repairs;

use App\Admin\Services\PropertyHealth\ProposesRepair;
use App\Admin\Services\PropertyHealth\RowWriter;
use Illuminate\Support\Facades\DB;

/**
 * Sets an owner's name and/or document number to values the reviewer types.
 */
class EditOwnerFields implements ProposesRepair
{
    private const FIELDS = ['name' => 'Name', 'identification_number' => 'Document number'];

    public function key(): string
    {
        return 'owners.edit-fields';
    }

    public function proposal(string $subjectType, string $subjectId): array
    {
        $owner = (array) DB::table('property_owners')->where('id', $subjectId)->first();

        return [
            'label' => 'Type the correct name or document',
            'description' => 'Replaces the stored values with the ones you enter. Leave a field as it is to keep it.',
            'fields' => array_map(
                fn (string $name, string $label) => ['name' => $name, 'label' => $label, 'type' => 'text', 'required' => false, 'value' => $owner[$name] ?? null],
                array_keys(self::FIELDS),
                array_values(self::FIELDS),
            ),
        ];
    }

    public function apply(array $params, RowWriter $writer): array
    {
        $ownerId = (string) ($params['subject_id'] ?? '');
        $changes = [];

        foreach (array_keys(self::FIELDS) as $field) {
            if (! array_key_exists($field, $params) || $params[$field] === null) {
                continue;
            }

            $value = trim((string) $params[$field]);

            if ($value === '' || mb_strlen($value) > 255) {
                throw Subject::invalid($field, 'Enter a value of 1 to 255 characters.');
            }

            $changes[$field] = $value;
        }

        if ($changes === []) {
            throw Subject::invalid('name', 'Enter a new name or document number.');
        }

        $writer->update('property_owners', $ownerId, $changes);

        return ['owner_id' => $ownerId, 'fields' => array_keys($changes)];
    }
}

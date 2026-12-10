<?php

namespace App\Admin\Services\PropertyHealth\Repairs;

use App\Admin\Services\PropertyHealth\ProposesRepair;
use App\Admin\Services\PropertyHealth\RowWriter;
use App\Enums\IdType;
use Illuminate\Support\Facades\DB;

/**
 * Gives an owner a document type the application knows.
 */
class SetOwnerType implements ProposesRepair
{
    public function key(): string
    {
        return 'owners.set-type';
    }

    public function proposal(string $subjectType, string $subjectId): array
    {
        $current = (string) DB::table('property_owners')->where('id', $subjectId)->value('identification_type');
        $suggestion = IdType::tryFrom(strtolower(trim($current)))?->value ?? IdType::fromIgac($current)?->value;

        return [
            'label' => 'Set the document type',
            'description' => 'Replaces the unknown type with one of the types the application supports.',
            'fields' => [[
                'name' => 'type',
                'label' => 'Document type',
                'type' => 'select',
                'required' => true,
                'value' => null,
                'suggestion' => $suggestion,
                'options' => array_map(fn (IdType $type) => ['value' => $type->value, 'label' => strtoupper($type->value)], IdType::cases()),
            ]],
        ];
    }

    public function apply(array $params, RowWriter $writer): array
    {
        $ownerId = (string) ($params['subject_id'] ?? '');
        $type = IdType::tryFrom((string) ($params['type'] ?? ''));

        if ($type === null) {
            throw Subject::invalid('type', 'Choose one of the supported document types.');
        }

        $writer->update('property_owners', $ownerId, ['identification_type' => $type->value]);

        return ['owner_id' => $ownerId, 'type' => $type->value];
    }
}

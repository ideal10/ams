<?php

namespace App\Admin\Services\PropertyHealth\Repairs;

use App\Admin\Services\PropertyHealth\ProposesRepair;
use App\Admin\Services\PropertyHealth\RowWriter;
use Illuminate\Support\Facades\DB;

/**
 * Points a record at an existing property type. The suggestion is the type
 * whose code is the first two characters of the property's cadastral code,
 * the rule the legacy migration used.
 */
class SetPropertyType implements ProposesRepair
{
    public function key(): string
    {
        return 'records.set-property-type';
    }

    public function proposal(string $subjectType, string $subjectId): array
    {
        $cadastralCode = (string) DB::table('property_records as r')
            ->join('properties as p', 'p.id', '=', 'r.property_id')
            ->where('r.id', $subjectId)
            ->value('p.cadastral_code');
        $types = DB::table('property_types')->whereNull('deleted_at')->orderBy('code')->get();
        $suggested = $types->firstWhere('code', substr(trim($cadastralCode), 0, 2));

        return [
            'label' => 'Set the property type',
            'description' => 'Points this record at one of the existing property types.',
            'fields' => [[
                'name' => 'property_type_id',
                'label' => 'Property type',
                'type' => 'select',
                'required' => true,
                'value' => null,
                'suggestion' => $suggested === null ? null : (string) $suggested->id,
                'help' => $suggested === null ? 'No type has the same code as the cadastral code prefix.' : 'Suggested: the type whose code matches the first two digits of the cadastral code.',
                'options' => $types->map(fn (object $type) => ['value' => (string) $type->id, 'label' => "{$type->code} - {$type->name}"])->all(),
            ]],
        ];
    }

    public function apply(array $params, RowWriter $writer): array
    {
        $recordId = (string) ($params['subject_id'] ?? '');
        $typeId = (int) ($params['property_type_id'] ?? 0);

        if (! DB::table('property_types')->where('id', $typeId)->whereNull('deleted_at')->exists()) {
            throw Subject::invalid('property_type_id', 'Choose an existing property type.');
        }

        $writer->update('property_records', $recordId, ['property_type_id' => $typeId]);

        return ['record_id' => $recordId, 'property_type_id' => $typeId];
    }
}

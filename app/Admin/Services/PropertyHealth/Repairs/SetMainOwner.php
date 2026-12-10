<?php

namespace App\Admin\Services\PropertyHealth\Repairs;

use App\Admin\Services\PropertyHealth\ProposesRepair;
use App\Admin\Services\PropertyHealth\RowWriter;

/**
 * Makes exactly one live owner of a property year the main owner. Without a
 * choice it picks the lowest-order owner, which is what the application does
 * today when several or none are flagged.
 */
class SetMainOwner implements ProposesRepair
{
    public function key(): string
    {
        return 'owners.set-main';
    }

    public function proposal(string $subjectType, string $subjectId): array
    {
        [$propertyId, $year] = Subject::propertyYear($subjectId);

        return [
            'label' => 'Choose the main owner',
            'description' => 'Flags one owner as main for this year and clears the flag on the others.',
            'fields' => [[
                'name' => 'main_owner_id',
                'label' => 'Main owner',
                'type' => 'select',
                'required' => false,
                'help' => 'Leave empty to use the lowest-order owner, as the application does now.',
                'options' => array_map(
                    fn (array $owner) => ['value' => $owner['id'], 'label' => "{$owner['order']}. {$owner['name']} ({$owner['identification_number']})".($owner['is_main'] ? ' - flagged main' : '')],
                    Subject::liveOwners($propertyId, $year),
                ),
            ]],
        ];
    }

    public function apply(array $params, RowWriter $writer): array
    {
        [$propertyId, $year] = Subject::propertyYear((string) ($params['subject_id'] ?? ''));
        $owners = Subject::liveOwners($propertyId, $year);

        if ($owners === []) {
            throw Subject::invalid('subject_id', 'This property year has no live owners.');
        }

        $mainId = filled($params['main_owner_id'] ?? null) ? (string) $params['main_owner_id'] : $owners[0]['id'];

        if (! in_array($mainId, array_column($owners, 'id'), true)) {
            throw Subject::invalid('main_owner_id', 'That owner does not belong to this property year.');
        }

        foreach ($owners as $owner) {
            $isMain = $owner['id'] === $mainId;

            if ((bool) $owner['is_main'] !== $isMain) {
                $writer->update('property_owners', $owner['id'], ['is_main' => $isMain]);
            }
        }

        return ['property_id' => $propertyId, 'fiscal_year' => $year, 'main_owner_id' => $mainId];
    }
}

<?php

namespace App\Admin\Services\PropertyHealth;

use App\Admin\Services\PropertyHealth\Repairs\CleanRegistrationNumber;
use App\Admin\Services\PropertyHealth\Repairs\CorrectText;
use App\Admin\Services\PropertyHealth\Repairs\EditOwnerFields;
use App\Admin\Services\PropertyHealth\Repairs\RecountOwnerTotal;
use App\Admin\Services\PropertyHealth\Repairs\RenumberOwnerOrder;
use App\Admin\Services\PropertyHealth\Repairs\RestoreProperty;
use App\Admin\Services\PropertyHealth\Repairs\SetMainOwner;
use App\Admin\Services\PropertyHealth\Repairs\SetOwnerType;
use App\Admin\Services\PropertyHealth\Repairs\SetPropertyType;

/**
 * Which repairs each check offers. A check that is not listed has none: its
 * findings can only be reviewed or dismissed.
 */
class RepairCatalog
{
    /**
     * @return array<string, ProposesRepair> Keyed by repair key.
     */
    public function actions(): array
    {
        $actions = [
            new SetMainOwner,
            new RenumberOwnerOrder,
            new RecountOwnerTotal,
            new SetOwnerType,
            new EditOwnerFields,
            new SetPropertyType,
            new CleanRegistrationNumber,
            new RestoreProperty,
            ...array_map(fn (string $mode) => new CorrectText($mode), array_keys(CorrectText::MODES)),
        ];

        $byKey = [];

        foreach ($actions as $action) {
            $byKey[$action->key()] = $action;
        }

        return $byKey;
    }

    /**
     * Repair keys offered for each check.
     *
     * @return array<string, list<string>>
     */
    public function offers(): array
    {
        $text = array_map(fn (array $mode) => $mode[0], array_values(CorrectText::MODES));

        return [
            'owners.multiple-main' => ['owners.set-main'],
            'owners.no-main' => ['owners.set-main'],
            'owners.duplicate-order' => ['owners.renumber-order'],
            'owners.total-mismatch' => ['owners.recount-total'],
            'owners.invalid-type' => ['owners.set-type'],
            'owners.blank-fields' => ['owners.edit-fields'],
            'owners.placeholder-document' => ['owners.edit-fields'],
            'records.bad-property-type' => ['records.set-property-type'],
            'properties.registration-format' => ['properties.clean-registration'],
            'properties.soft-deleted' => ['properties.restore'],
            'text.invalid-utf8' => $text,
            'text.mojibake' => $text,
            'text.whitespace' => $text,
        ];
    }

    /**
     * @return array<string, ProposesRepair> The repairs a check offers, keyed by repair key.
     */
    public function forCheck(string $checkKey): array
    {
        $all = $this->actions();

        return collect($this->offers()[$checkKey] ?? [])->mapWithKeys(fn (string $key) => [$key => $all[$key]])->all();
    }
}

<?php

namespace App\Office\Services\Treasury\PropertyMutation;

use App\Office\Enums\Treasury\PropertyMutationEffectAction;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyMutation\PropertyMutationLine;
use App\Office\Models\Treasury\PropertyOwner;
use App\Office\Models\Treasury\PropertyRecord;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Support\Collection;

/**
 * A property fiscal year's data in the shape of a mutation line: the live data,
 * so the editor can prefill an inscription and the user only changes what the
 * resolution changes, or what an applied line cancelled.
 */
class PropertyMutationLookup
{
    public function __construct(
        protected PropertyMutationValidator $validator,
    ) {}

    /**
     * @return array{exists: bool, trashed: bool, record: array<string, mixed>|null, owners: list<array<string, mixed>>}
     */
    public function current(string $cadastralCode, int $fiscalYear): array
    {
        $property = Property::withTrashed()->firstWhere('cadastral_code', trim($cadastralCode));
        $record = $this->validator->liveRecords($property, $fiscalYear)->first();

        return [
            'exists' => $property !== null,
            'trashed' => (bool) $property?->trashed(),
            'record' => $record === null ? null : $this->recordToArray($record),
            'owners' => $property === null ? [] : $this->ownersToArray($property->owners()->inYear($fiscalYear)->get()),
        ];
    }

    /**
     * What an applied line cancelled, rebuilt from its effects ledger.
     *
     * @return array{exists: bool, trashed: bool, record: array<string, mixed>|null, owners: list<array<string, mixed>>}
     */
    public function cancelled(PropertyMutationLine $line): array
    {
        $cancelled = $line->effects
            ->where('action', PropertyMutationEffectAction::CANCELLED)
            ->pluck('subject')
            ->filter();

        $record = $cancelled->first(fn ($subject): bool => $subject instanceof PropertyRecord);

        return [
            'exists' => $line->property_id !== null,
            'trashed' => false,
            'record' => $record === null ? null : $this->recordToArray($record),
            'owners' => $this->ownersToArray($cancelled->filter(fn ($subject): bool => $subject instanceof PropertyOwner)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function recordToArray(PropertyRecord $record): array
    {
        return [
            'address' => $record->address,
            'appraisal_value' => MoneyFactory::toDecimalString($record->appraisal_value),
            'hectares' => $record->hectares,
            'square_meters' => $record->square_meters,
            'built_area' => $record->built_area,
            'stratum' => $record->stratum,
            'rate_per_mille' => $record->rate_per_mille,
            'property_type_id' => $record->property_type_id,
            'economic_destination_code' => $record->economic_destination_code,
            'economic_destination_id' => $record->economic_destination_id,
            'paid_at' => $record->paid_at === null ? null : LocalDate::of($record->paid_at),
            'settled_at' => $record->settled_at === null ? null : LocalDate::of($record->settled_at),
        ];
    }

    /**
     * @param  Collection<int, PropertyOwner>  $owners
     * @return list<array<string, mixed>>
     */
    protected function ownersToArray(Collection $owners): array
    {
        return $owners->sortBy('order')->map(fn (PropertyOwner $owner): array => [
            'order' => (int) $owner->order,
            'name' => $owner->name,
            'identification_type' => $owner->identification_type?->value,
            'identification_number' => $owner->identification_number,
            'is_main' => $owner->is_main,
        ])->values()->all();
    }
}

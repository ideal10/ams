<?php

namespace Tests\Private\Feature\PropertyMutation\Concerns;

use App\Enums\IdType;
use App\Private\Enums\Treasury\PropertyMutationIssueSeverity;
use App\Private\Enums\Treasury\PropertyMutationOperation;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutation;
use App\Private\Services\Treasury\PropertyMutation\PropertyMutationIssueData;
use App\Private\Services\Treasury\PropertyMutation\PropertyMutationValidation;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Database\Factories\Private\Models\Treasury\PropertyMutation\PropertyMutationFactory;
use Database\Factories\Private\Models\Treasury\PropertyMutation\PropertyMutationLineFactory;
use Database\Factories\Private\Models\Treasury\PropertyMutation\PropertyMutationLineOwnerFactory;
use Database\Factories\Private\Models\Treasury\PropertyOwnerFactory;
use Database\Factories\Private\Models\Treasury\PropertyRecordFactory;
use Illuminate\Support\Arr;

/**
 * A property with one fiscal year of data and drafts that edit it. Defaults
 * line up so a replacement (Cancela + Inscribe) with no overrides changes
 * nothing and raises no issues.
 */
trait BuildsPropertyMutations
{
    protected const CODE = '0100000000010001000000000';

    protected const YEAR = 2026;

    protected const MAIN_DOCUMENT = '1000000001';

    /**
     * @param  array<string, mixed>  $record
     */
    protected function makeProperty(array $record = [], int $year = self::YEAR, string $code = self::CODE): Property
    {
        $property = Property::withTrashed()->firstWhere('cadastral_code', $code)
            ?? PropertyFactory::new()->create(['cadastral_code' => $code]);

        PropertyRecordFactory::new()->create([
            'property_id' => $property->id,
            'fiscal_year' => $year,
            'address' => 'CALLE 1 # 2-3',
            'appraisal_value' => 10000,
            'stratum' => 2,
            'hectares' => 0,
            'square_meters' => 120,
            'built_area' => 80,
            'economic_destination_code' => 'A',
            ...$record,
        ]);

        PropertyOwnerFactory::new()->create([
            'property_id' => $property->id,
            'fiscal_year' => $year,
            'order' => 1,
            'is_main' => true,
            'identification_type' => 'cc',
            'identification_number' => self::MAIN_DOCUMENT,
        ]);

        return $property;
    }

    /**
     * The Cancela + Inscribe lines that replace a property fiscal year's data.
     *
     * @param  array<string, mixed>  $inscribe  Inscribe line overrides; `cadastral_code` and `fiscal_year` apply to both lines
     * @return list<array<string, mixed>>
     */
    protected function replacement(array $inscribe = []): array
    {
        return [
            [
                'operation' => PropertyMutationOperation::CANCEL,
                ...Arr::only($inscribe, ['cadastral_code', 'fiscal_year']),
            ],
            ['operation' => PropertyMutationOperation::INSCRIBE, ...$inscribe],
        ];
    }

    /**
     * @param  list<array<string, mixed>>|null  $lines  Line attributes, a replacement of the default year when null; `owners` holds owner attribute overrides
     * @param  array<string, mixed>  $mutation
     */
    protected function makeDraft(?array $lines = null, array $mutation = []): PropertyMutation
    {
        $draft = PropertyMutationFactory::new()->create($mutation);

        foreach ($lines ?? $this->replacement() as $index => $attributes) {
            $isCancel = ($attributes['operation'] ?? null) === PropertyMutationOperation::CANCEL;
            $owners = Arr::pull($attributes, 'owners', $isCancel ? [] : [[]]);

            $line = PropertyMutationLineFactory::new()->create([
                'mutation_id' => $draft->id,
                'position' => $index + 1,
                'cadastral_code' => self::CODE,
                'fiscal_year' => self::YEAR,
                'address' => 'CALLE 1 # 2-3',
                'appraisal_value' => '10000.00',
                'stratum' => 2,
                'hectares' => 0,
                'square_meters' => 120,
                'built_area' => 80,
                'economic_destination_code' => 'A',
                ...$attributes,
            ]);

            foreach ($owners as $ownerIndex => $owner) {
                PropertyMutationLineOwnerFactory::new()->create([
                    'line_id' => $line->id,
                    'order' => $ownerIndex + 1,
                    'is_main' => $ownerIndex === 0,
                    'identification_type' => IdType::CC,
                    'identification_number' => $ownerIndex === 0 ? self::MAIN_DOCUMENT : fake()->numerify('##########'),
                    ...$owner,
                ]);
            }
        }

        return $draft->refresh();
    }

    /**
     * @return list<string>
     */
    protected function issueCodes(PropertyMutationValidation $validation, ?PropertyMutationIssueSeverity $severity = null): array
    {
        return array_values(array_map(
            fn (PropertyMutationIssueData $issue): string => $issue->code,
            array_filter($validation->issues, fn (PropertyMutationIssueData $issue): bool => $severity === null || $issue->severity === $severity),
        ));
    }
}

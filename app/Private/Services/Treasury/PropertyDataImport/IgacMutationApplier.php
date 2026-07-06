<?php

namespace App\Private\Services\Treasury\PropertyDataImport;

use App\Enums\IdType;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyType;

/**
 * Applies parsed IGAC data to v0.2 property models.
 *
 * Behavior ported from v0.1 (PredialIgacUpdateJob::handle_r1/handle_r2 and
 * UpdateIgacController::inscribe_predio/cancel_predio) with two upgrades:
 * cancels are soft deletes on the fiscal-year record/owner, and stratum
 * updates no longer depend on the buggy v0.1 predio_tipo check.
 */
class IgacMutationApplier
{
    public function applyR1(IgacR1Data $data): void
    {
        $property = Property::withTrashed()->firstWhere('cadastral_code', $data->cadastral_code);

        if ($property === null) {
            $property = new Property;
            $property->cadastral_code = $data->cadastral_code;
            $property->save();
        } elseif ($property->trashed()) {
            $property->restore();
        }

        $fiscalYear = $data->date->year;

        $owner = $property->owners()
            ->where('fiscal_year', $fiscalYear)
            ->where('order', $data->owner_order)
            ->first() ?? $property->owners()->make();

        $owner->forceFill([
            'fiscal_year' => $fiscalYear,
            'order' => $data->owner_order,
            'total' => $data->owner_total,
            'name' => $data->owner_name,
            'identification_type' => $this->resolveIdType($data->document_type),
            'identification_number' => $data->document,
            'is_main' => $data->owner_order === 1,
        ])->save();

        if ($property->records()->where('fiscal_year', $fiscalYear)->doesntExist()) {
            $propertyType = PropertyType::firstWhere('code', $data->property_type_code)
                ?? PropertyType::where('code', '!=', '00')->orderBy('id')->first();

            $property->records()->make()->forceFill([
                'fiscal_year' => $fiscalYear,
                'address' => $data->address,
                'appraisal_value' => $data->appraisal_value,
                'hectares' => $data->hectares,
                'square_meters' => $data->square_meters,
                'built_area' => $data->built_area,
                'property_type_id' => $propertyType?->id,
                'economic_destination_code' => $data->economic_destination_code,
            ])->save();
        }
    }

    public function applyR2(IgacR2Data $data): void
    {
        $property = Property::firstWhere('cadastral_code', $data->cadastral_code);

        $record = $property?->records()->orderByDesc('fiscal_year')->first();

        $record?->forceFill(['stratum' => $data->stratum])->save();
    }

    public function applyRes(IgacResData $data): void
    {
        if ($data->cancels) {
            $this->cancel($data);

            return;
        }

        if ($data->inscribes && $data->payload !== null) {
            $this->applyR1($data->payload);
        }
    }

    protected function resolveIdType(string $igacCode): ?IdType
    {
        return match ($igacCode) {
            'R' => IdType::RC,
            'T' => IdType::TI,
            'C' => IdType::CC,
            'E' => IdType::CE,
            'N' => IdType::NIT,
            'P' => IdType::PP,
            'U' => IdType::NUIP,
            default => null,
        };
    }

    protected function cancel(IgacResData $data): void
    {
        $property = Property::firstWhere('cadastral_code', $data->cadastral_code);

        if ($property === null) {
            return;
        }

        $property->records()
            ->where('fiscal_year', $data->date->year)
            ->get()
            ->each(fn ($record) => $record->delete());

        if ($data->payload?->document) {
            $property->owners()
                ->where('identification_number', $data->payload->document)
                ->get()
                ->each(fn ($owner) => $owner->delete());
        }
    }
}
